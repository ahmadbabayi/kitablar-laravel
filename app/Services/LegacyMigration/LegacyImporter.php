<?php

declare(strict_types=1);

namespace App\Services\LegacyMigration;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;
use Throwable;

/**
 * Imports a validated plan into the application SQLite database inside one
 * transaction, after verifying the connection, foreign keys, empty target
 * tables and the published asset tree.
 */
final class LegacyImporter
{
    private const TABLES = [
        'languages',
        'users',
        'people',
        'books',
        'book_person',
        'tags',
        'book_tag',
        'book_files',
        'book_images',
        'comments',
        'contact_messages',
        'sessions',
        'password_reset_tokens',
    ];

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly string $diskRoot,
        private readonly bool $requireApplicationDatabase = true,
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function import(LegacyPlan $plan, bool $verifyAssets = true): array
    {
        if (! $plan->isReady()) {
            throw new RuntimeException('Plan has unresolved blockers; import refused.');
        }

        $this->assertConnection();

        $foreignKeys = (int) $this->db->selectOne('PRAGMA foreign_keys')->foreign_keys;

        if ($foreignKeys !== 1) {
            throw new RuntimeException('PRAGMA foreign_keys is not enabled.');
        }

        if ($verifyAssets) {
            $this->assertPublishedAssets($plan);
        }

        $languageRowsExist = $this->assertTargetTables();

        $this->db->beginTransaction();

        try {
            if (! $languageRowsExist) {
                $this->insertRows('languages', $plan->languages);
            }

            $this->insertRows('users', $plan->users);
            $this->insertRows('people', $plan->people);
            $this->insertRows('books', $plan->books);
            $this->insertRows('book_person', $plan->bookPerson);
            $this->insertRows('tags', $plan->tags);
            $this->insertRows('book_tag', $plan->bookTag);
            $this->insertRows('book_files', $plan->bookFiles);
            $this->insertRows('book_images', $plan->bookImages);

            $this->assertImportedState($plan, $verifyAssets);

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->transactionLevel() > 0) {
                $this->db->rollBack();
            }

            throw $exception;
        }

        return $plan->counts;
    }

    private function assertConnection(): void
    {
        $driver = $this->db->getDriverName();
        $database = $this->db->getDatabaseName();

        if ($driver !== 'sqlite') {
            throw new RuntimeException("Import requires the sqlite driver, got {$driver}.");
        }

        if (! $this->requireApplicationDatabase) {
            return;
        }

        if ($database === ':memory:') {
            throw new RuntimeException('Import refuses an in-memory database.');
        }

        $expected = realpath(database_path('database.sqlite'));
        $actual = realpath($database);

        if ($expected === false || $actual === false || $expected !== $actual) {
            throw new RuntimeException('Import connection does not resolve to database/database.sqlite.');
        }
    }

    /**
     * @return bool Whether the exact approved language rows already exist.
     */
    private function assertTargetTables(): bool
    {
        $languageRowsExist = false;

        foreach (self::TABLES as $table) {
            $count = (int) $this->db->table($table)->count();

            if ($table === 'languages') {
                if ($count === 0) {
                    continue;
                }

                $languageRowsExist = true;

                continue;
            }

            if ($count !== 0) {
                throw new RuntimeException("Target table {$table} is not empty ({$count} rows); import refused.");
            }
        }

        if ($languageRowsExist) {
            $this->assertLanguagesMatch();
        }

        return $languageRowsExist;
    }

    private function assertLanguagesMatch(): void
    {
        $expected = [];

        foreach (PlanBuilder::LANGUAGE_MAP as $id => $language) {
            $expected[] = [
                'id' => $id,
                'code' => $language['code'],
                'label' => $language['label'],
                'direction' => $language['direction'],
            ];
        }

        $actual = $this->db->table('languages')
            ->select(['id', 'code', 'label', 'direction'])
            ->orderBy('id')
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();

        if ($actual !== $expected) {
            throw new RuntimeException('Existing language rows do not match the approved mapping.');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertRows(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $columns = count($rows[0]);
        $chunk = max(1, intdiv(900, max(1, $columns)));

        foreach (array_chunk($rows, $chunk) as $batch) {
            $this->db->table($table)->insert($batch);
        }
    }

    private function assertPublishedAssets(LegacyPlan $plan): void
    {
        $root = realpath($this->diskRoot);

        if ($root === false || ! is_dir($root)) {
            throw new RuntimeException('Local disk root is not readable.');
        }

        $expected = [];

        foreach ($plan->assets as $asset) {
            $relative = $asset['relative'];
            $expected[$relative] = true;
            $path = $root.'/'.$relative;

            if (! is_file($path) || is_link($path)) {
                throw new RuntimeException("Published asset is missing or not regular: {$relative}");
            }

            if (filesize($path) !== $asset['size'] || hash_file('sha256', $path) !== $asset['sha256']) {
                throw new RuntimeException("Published asset failed verification: {$relative}");
            }
        }

        $destination = $root.'/books/legacy';

        if (! is_dir($destination) || is_link($destination)) {
            throw new RuntimeException('Published books/legacy tree is missing.');
        }

        $found = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($destination, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isLink() || ! $file->isFile()) {
                throw new RuntimeException('Published tree contains a non-regular entry.');
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);
            $found[$relative] = true;
        }

        if (array_diff_key($expected, $found) !== [] || array_diff_key($found, $expected) !== []) {
            throw new RuntimeException('Published asset inventory does not match the plan.');
        }
    }

    private function assertImportedState(LegacyPlan $plan, bool $verifyAssets): void
    {
        foreach ($plan->counts as $table => $expected) {
            if ($table === 'assets') {
                continue;
            }

            $actual = (int) $this->db->table($table)->count();

            if ($actual !== $expected) {
                throw new RuntimeException("Imported count mismatch for {$table}: expected {$expected}, found {$actual}.");
            }
        }

        $bookIds = array_map(static fn (array $book): int => (int) $book['id'], $plan->books);
        $importedBookIds = $this->db->table('books')->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        if (array_diff($bookIds, $importedBookIds) !== []) {
            throw new RuntimeException('Imported book IDs do not match the plan.');
        }

        $coverBookIds = $this->db->table('book_images')->where('role', 'cover')->pluck('book_id')
            ->map(static fn ($id): int => (int) $id)->all();
        $plannedCoverIds = array_map(static fn (array $image): int => (int) $image['book_id'], $plan->bookImages);

        sort($coverBookIds);
        sort($plannedCoverIds);

        if ($coverBookIds !== $plannedCoverIds) {
            throw new RuntimeException('Imported cover rows do not match the plan.');
        }

        $filePaths = $this->db->table('book_files')->pluck('path')->all();
        $plannedFilePaths = array_map(static fn (array $file): string => $file['path'], $plan->bookFiles);

        sort($filePaths);
        sort($plannedFilePaths);

        if ($filePaths !== $plannedFilePaths) {
            throw new RuntimeException('Imported book file paths do not match the plan.');
        }

        $imagePaths = $this->db->table('book_images')->get(['path', 'thumbnail_path'])->map(
            static fn ($row): array => [(string) $row->path, (string) $row->thumbnail_path]
        )->all();
        $plannedImagePaths = array_map(
            static fn (array $image): array => [$image['path'], $image['thumbnail_path']],
            $plan->bookImages
        );

        sort($imagePaths);
        sort($plannedImagePaths);

        if ($imagePaths !== $plannedImagePaths) {
            throw new RuntimeException('Imported image paths do not match the plan.');
        }

        if ($verifyAssets) {
            $root = realpath($this->diskRoot);

            if ($root === false) {
                throw new RuntimeException('Local disk root is not readable.');
            }

            foreach ($this->db->table('book_files')->pluck('path')->all() as $path) {
                if (! is_file($root.'/'.$path)) {
                    throw new RuntimeException("Imported book file path is missing on disk: {$path}");
                }
            }

            $images = $this->db->table('book_images')->get(['path', 'thumbnail_path']);

            foreach ($images as $image) {
                if (! is_file($root.'/'.$image->path) || ! is_file($root.'/'.$image->thumbnail_path)) {
                    throw new RuntimeException('Imported image path is missing on disk.');
                }
            }
        }

        $integrity = $this->db->select('PRAGMA integrity_check');
        $integrityValues = array_map(static fn ($row): string => (string) ((array) $row)['integrity_check'], $integrity);

        if ($integrityValues !== ['ok']) {
            throw new RuntimeException('integrity_check did not return ok.');
        }

        $foreignKeyCheck = $this->db->select('PRAGMA foreign_key_check');

        if ($foreignKeyCheck !== []) {
            throw new RuntimeException('foreign_key_check returned rows.');
        }
    }
}
