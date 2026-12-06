<?php

declare(strict_types=1);

namespace App\Services\LegacyMigration;

use PDO;
use RuntimeException;

/**
 * Builds the single deterministic migration plan from the private reference
 * database and the read-only legacy asset tree.
 *
 * The builder only ever opens the reference database read-only and only reads
 * the columns required by the approved mapping. It never reads users.password,
 * contact messages, comments or sessions.
 */
final class PlanBuilder
{
    public const DEFAULT_EXPECTED_COUNTS = [
        'authors' => 499,
        'book_author' => 915,
        'book_files' => 1038,
        'book_tag' => 822,
        'books' => 1012,
        'tags' => 53,
        'users' => 23,
    ];

    public const DEFAULT_EXPECTED_FORMATS = [
        'pdf' => 831,
        'html' => 125,
        'doc' => 31,
        'epub' => 25,
        'exe' => 10,
        'apk' => 8,
        'txt' => 8,
    ];

    public const LANGUAGE_MAP = [
        1 => ['code' => 'az-Arab', 'label' => 'Azerbaijani (Arabic script)', 'direction' => 'rtl'],
        2 => ['code' => 'az-Latn', 'label' => 'Azerbaijani (Latin script)', 'direction' => 'ltr'],
        3 => ['code' => 'fa', 'label' => 'Persian', 'direction' => 'rtl'],
        4 => ['code' => 'tr', 'label' => 'Turkish', 'direction' => 'ltr'],
        5 => ['code' => 'en', 'label' => 'English', 'direction' => 'ltr'],
    ];

    /** @var list<int> */
    private array $bookIds = [];

    /** @var array<int, true> */
    private array $bookIdSet = [];

    /** @var array<string, true> */
    private array $destinationPaths = [];

    /** @var list<array<string, mixed>> */
    private array $assets = [];

    /** @var list<array<string, mixed>> */
    private array $exceptions = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> */
    private array $blockers = [];

    /**
     * @param  array<string, int>  $expectedCounts
     * @param  array<string, int>  $expectedFormats
     */
    public function __construct(
        private readonly string $referencePath,
        private readonly string $assetSourceRoot,
        private readonly string $localDiskRoot,
        private readonly array $expectedCounts = self::DEFAULT_EXPECTED_COUNTS,
        private readonly array $expectedFormats = self::DEFAULT_EXPECTED_FORMATS,
        private readonly int $expectedCoverPairs = 448,
        private readonly int $expectedBooksWithoutCover = 564,
        private readonly ?string $expectedLocalDiskRoot = null,
    ) {
    }

    public function build(): LegacyPlan
    {
        $this->reset();

        $this->assertPreflight();

        $referenceSha256 = hash_file('sha256', $this->referencePath);

        if ($referenceSha256 === false) {
            throw new RuntimeException('Could not hash the reference database.');
        }

        $pdo = $this->openReference();

        $authorRows = $pdo->query('SELECT id, author FROM authors ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $tagRows = $pdo->query('SELECT id, tag, language_id FROM tags ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $userRows = $pdo->query(
            'SELECT id, username, email, avatar, created_at, updated_at, is_admin, is_confirmed, is_deleted '
            .'FROM users ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $bookRows = $pdo->query(
            'SELECT id, title, translator, language, isbn, description, keywords, active, allow_comments, hits, user_id, date '
            .'FROM books ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $bookAuthorRows = $pdo->query('SELECT book_id, author_id FROM book_author ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
        $bookTagRows = $pdo->query('SELECT book_id, tag_id FROM book_tag ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
        $bookFileRows = $pdo->query(
            'SELECT id, book_id, file_name, format, download, date FROM book_files ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $pdo = null;

        $this->validateCounts([
            'authors' => count($authorRows),
            'book_author' => count($bookAuthorRows),
            'book_files' => count($bookFileRows),
            'book_tag' => count($bookTagRows),
            'books' => count($bookRows),
            'tags' => count($tagRows),
            'users' => count($userRows),
        ]);

        $this->bookIds = array_map(static fn (array $row): int => (int) $row['id'], $bookRows);
        $this->bookIdSet = array_fill_keys($this->bookIds, true);

        $languages = $this->buildLanguages();
        $users = $this->buildUsers($userRows);
        $userIdSet = array_fill_keys(array_map(static fn (array $row): int => (int) $row['id'], $users), true);

        [$people, $translatorPeople] = $this->buildPeople($authorRows, $bookRows);
        $books = $this->buildBooks($bookRows, $userIdSet);
        $bookPerson = $this->buildBookPerson($bookAuthorRows, $bookRows, $translatorPeople);
        $tags = $this->buildTags($tagRows);
        $bookTag = $this->buildBookTag($bookTagRows);
        $bookFiles = $this->buildBookFiles($bookFileRows);
        $bookDateById = [];

        foreach ($bookRows as $row) {
            $bookDateById[(int) $row['id']] = (int) $row['date'];
        }

        $bookImages = $this->buildBookImages($bookDateById);

        $this->assertNoDuplicateDestinations();

        return new LegacyPlan(
            referencePath: $this->referencePath,
            referenceSha256: $referenceSha256,
            assetSourceRoot: $this->assetSourceRoot,
            localDiskRoot: $this->localDiskRoot,
            languages: $languages,
            users: $users,
            people: $people,
            books: $books,
            bookPerson: $bookPerson,
            tags: $tags,
            bookTag: $bookTag,
            bookFiles: $bookFiles,
            bookImages: $bookImages,
            assets: $this->assets,
            counts: [
                'languages' => count($languages),
                'users' => count($users),
                'people' => count($people),
                'books' => count($books),
                'book_person' => count($bookPerson),
                'tags' => count($tags),
                'book_tag' => count($bookTag),
                'book_files' => count($bookFiles),
                'book_images' => count($bookImages),
                'assets' => count($this->assets),
            ],
            exceptions: $this->exceptions,
            warnings: $this->warnings,
            blockers: $this->blockers,
        );
    }

    private function reset(): void
    {
        $this->bookIds = [];
        $this->bookIdSet = [];
        $this->destinationPaths = [];
        $this->assets = [];
        $this->exceptions = [];
        $this->warnings = [];
        $this->blockers = [];
    }

    private function assertPreflight(): void
    {
        foreach ([$this->referencePath, $this->assetSourceRoot, $this->localDiskRoot] as $path) {
            if (! file_exists($path) && ! is_link($path)) {
                throw new RuntimeException("Required path is absent: {$path}");
            }

            if (is_link($path)) {
                throw new RuntimeException("Required path is a symlink: {$path}");
            }
        }

        if (! is_file($this->referencePath) || ! is_readable($this->referencePath)) {
            throw new RuntimeException('Reference database is not a readable regular file.');
        }

        if (! is_dir($this->assetSourceRoot) || ! is_readable($this->assetSourceRoot)) {
            throw new RuntimeException('Legacy asset source is not a readable directory.');
        }

        if (! is_dir($this->localDiskRoot) || ! is_readable($this->localDiskRoot)) {
            throw new RuntimeException('Laravel local disk root is not a readable directory.');
        }

        $expectedLocalRoot = realpath($this->expectedLocalDiskRoot ?? storage_path('app/private'));

        if ($expectedLocalRoot === false || realpath($this->localDiskRoot) !== $expectedLocalRoot) {
            throw new RuntimeException('Local disk root is not storage/app/private.');
        }
    }

    private function openReference(): PDO
    {
        $pdo = new PDO('sqlite:'.$this->referencePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        $pdo->exec('PRAGMA query_only = ON');

        return $pdo;
    }

    /**
     * @param  array<string, int>  $actual
     */
    private function validateCounts(array $actual): void
    {
        foreach ($this->expectedCounts as $table => $expected) {
            $count = $actual[$table] ?? null;

            if ($count !== $expected) {
                $this->blockers[] = "Count mismatch for {$table}: expected {$expected}, found ".($count ?? 'missing').'.';
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildLanguages(): array
    {
        $languages = [];

        foreach (self::LANGUAGE_MAP as $id => $language) {
            $languages[] = [
                'id' => $id,
                'code' => $language['code'],
                'label' => $language['label'],
                'direction' => $language['direction'],
            ];
        }

        return $languages;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function buildUsers(array $rows): array
    {
        $users = [];
        $usernames = [];
        $emails = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $username = (string) $row['username'];
            $email = (string) $row['email'];

            if (trim($username) === '') {
                $this->blockers[] = "User {$id} has an empty username.";
            }

            if (trim($email) === '' || $email === '0') {
                $this->blockers[] = "User {$id} has an empty or zero email.";
            }

            $usernameKey = mb_strtolower($username, 'UTF-8');
            $emailKey = mb_strtolower($email, 'UTF-8');

            if (isset($usernames[$usernameKey])) {
                $this->blockers[] = "Case-insensitive username conflict at user {$id}.";
            }

            if (isset($emails[$emailKey])) {
                $this->blockers[] = "Case-insensitive email conflict at user {$id}.";
            }

            $usernames[$usernameKey] = true;
            $emails[$emailKey] = true;

            if ((string) $row['avatar'] !== 'default.jpg') {
                $this->warnings[] = "User {$id} has a non-default avatar that the new schema does not store.";
            }

            $users[] = [
                'id' => $id,
                'username' => $username,
                'email' => $email,
                'password' => null,
                'role' => 'member',
                'email_verified_at' => null,
                'remember_token' => null,
                'deleted_at' => null,
                'created_at' => $this->epochToUtc((int) $row['created_at'], "users.created_at for user {$id}"),
                'updated_at' => $this->epochToUtc((int) $row['updated_at'], "users.updated_at for user {$id}"),
            ];
        }

        return $users;
    }

    /**
     * @param  list<array<string, mixed>>  $authorRows
     * @param  list<array<string, mixed>>  $bookRows
     * @return array{0: list<array<string, mixed>>, 1: array<string, int>}
     */
    private function buildPeople(array $authorRows, array $bookRows): array
    {
        $people = [];
        $authorIds = [];

        foreach ($authorRows as $row) {
            $id = (int) $row['id'];

            if (isset($authorIds[$id])) {
                $this->blockers[] = "Duplicate author id {$id}.";
            }

            $authorIds[$id] = true;
            $people[] = ['id' => $id, 'name' => (string) $row['author']];
        }

        $nextId = $authorIds === [] ? 1 : max(array_keys($authorIds)) + 1;
        $translatorPeople = [];

        foreach ($bookRows as $row) {
            $translator = (string) $row['translator'];

            if (trim($translator) === '' || $translator === '0') {
                continue;
            }

            if (! isset($translatorPeople[$translator])) {
                $translatorPeople[$translator] = $nextId;
                $people[] = ['id' => $nextId, 'name' => $translator];
                $nextId++;
            }
        }

        return [$people, $translatorPeople];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, true>  $userIdSet
     * @return list<array<string, mixed>>
     */
    private function buildBooks(array $rows, array $userIdSet): array
    {
        $books = [];
        $slugs = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $title = (string) $row['title'];
            $languageCode = (int) $row['language'];
            $active = (int) $row['active'];
            $allowComments = (int) $row['allow_comments'];
            $userId = (int) $row['user_id'];

            if (trim($title) === '') {
                $this->blockers[] = "Book {$id} has an empty title.";
            }

            $languageId = match (true) {
                $languageCode === 0 => null,
                $languageCode >= 1 && $languageCode <= 5 => $languageCode,
                $languageCode === 6 => null,
                default => null,
            };

            if (! in_array($languageCode, [0, 1, 2, 3, 4, 5, 6], true)) {
                $this->blockers[] = "Book {$id} has unknown language code {$languageCode}.";
            }

            if (! in_array($active, [0, 1], true)) {
                $this->blockers[] = "Book {$id} has invalid active value {$active}.";
            }

            if (! in_array($allowComments, [0, 1], true)) {
                $this->blockers[] = "Book {$id} has invalid allow_comments value {$allowComments}.";
            }

            $createdBy = null;

            if ($userId !== 0) {
                if (isset($userIdSet[$userId])) {
                    $createdBy = $userId;
                } else {
                    $this->warnings[] = "Book {$id} references unmatched user {$userId}; created_by_user_id set to NULL.";
                }
            }

            $isbn = trim((string) $row['isbn']);
            $isbn = ($isbn === '' || $isbn === '0') ? null : (string) $row['isbn'];

            $slug = $this->slugify($title).'-'.$id;

            if (isset($slugs[$slug])) {
                $this->blockers[] = "Duplicate generated slug for book {$id}.";
            }

            $slugs[$slug] = true;

            $books[] = [
                'id' => $id,
                'title' => $title,
                'slug' => $slug,
                'language_id' => $languageId,
                'created_by_user_id' => $createdBy,
                'isbn' => $isbn,
                'description' => $row['description'],
                'keywords' => $row['keywords'],
                'status' => $active === 1 ? 'published' : 'draft',
                'allow_comments' => $allowComments,
                'view_count' => (int) $row['hits'],
                'created_at' => $this->epochToUtc((int) $row['date'], "books.date for book {$id}"),
                'updated_at' => null,
            ];
        }

        return $books;
    }

    /**
     * @param  list<array<string, mixed>>  $bookAuthorRows
     * @param  list<array<string, mixed>>  $bookRows
     * @param  array<string, int>  $translatorPeople
     * @return list<array<string, mixed>>
     */
    private function buildBookPerson(array $bookAuthorRows, array $bookRows, array $translatorPeople): array
    {
        $rows = [];
        $seen = [];

        foreach ($bookAuthorRows as $row) {
            $bookId = (int) $row['book_id'];
            $authorId = (int) $row['author_id'];
            $key = $bookId.'|'.$authorId.'|author';

            if (isset($seen[$key])) {
                $this->blockers[] = "Duplicate book_author pair for book {$bookId} and author {$authorId}.";
            }

            $seen[$key] = true;
            $rows[] = [
                'book_id' => $bookId,
                'person_id' => $authorId,
                'role' => 'author',
                'sort_order' => 0,
            ];
        }

        foreach ($bookRows as $row) {
            $translator = (string) $row['translator'];

            if (trim($translator) === '' || $translator === '0') {
                continue;
            }

            $bookId = (int) $row['id'];
            $personId = $translatorPeople[$translator];
            $key = $bookId.'|'.$personId.'|translator';

            if (isset($seen[$key])) {
                $this->blockers[] = "Duplicate translator relation for book {$bookId}.";
            }

            $seen[$key] = true;
            $rows[] = [
                'book_id' => $bookId,
                'person_id' => $personId,
                'role' => 'translator',
                'sort_order' => 0,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function buildTags(array $rows): array
    {
        $tags = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $languageCode = (int) $row['language_id'];

            if (trim((string) $row['tag']) === '') {
                $this->blockers[] = "Tag {$id} has an empty name.";
            }

            $languageId = match (true) {
                $languageCode === 0 => null,
                $languageCode >= 1 && $languageCode <= 5 => $languageCode,
                default => null,
            };

            if (! in_array($languageCode, [0, 1, 2, 3, 4, 5], true)) {
                $this->blockers[] = "Tag {$id} has unknown language code {$languageCode}.";
            }

            $tags[] = [
                'id' => $id,
                'name' => (string) $row['tag'],
                'language_id' => $languageId,
            ];
        }

        return $tags;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function buildBookTag(array $rows): array
    {
        $pairs = [];
        $duplicates = [];

        foreach ($rows as $row) {
            $bookId = (int) $row['book_id'];
            $tagId = (int) $row['tag_id'];
            $key = $bookId.'|'.$tagId;

            if (isset($pairs[$key])) {
                $duplicates[] = ['book_id' => $bookId, 'tag_id' => $tagId];

                continue;
            }

            $pairs[$key] = ['book_id' => $bookId, 'tag_id' => $tagId];
        }

        if ($duplicates !== []) {
            $this->exceptions[] = [
                'kind' => 'collapsed_book_tag_duplicates',
                'count' => count($duplicates),
                'pairs' => $duplicates,
            ];
        }

        return array_values($pairs);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function buildBookFiles(array $rows): array
    {
        $files = [];
        $formatCounts = [];
        $seenPaths = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $bookId = (int) $row['book_id'];
            $fileName = (string) $row['file_name'];
            $format = strtolower((string) $row['format']);

            $formatCounts[$format] = ($formatCounts[$format] ?? 0) + 1;

            if (! $this->isSafeBasename($fileName)) {
                $this->blockers[] = "Unsafe file_name on book_files row {$id}.";
                $this->exceptions[] = ['kind' => 'unsafe_book_file_name', 'file_id' => $id, 'book_id' => $bookId];

                continue;
            }

            if (! isset($this->bookIdSet[$bookId])) {
                $this->blockers[] = "book_files row {$id} references missing book {$bookId}.";

                continue;
            }

            $sourceRelative = 'bk'.$bookId.'/'.$fileName;
            $destinationRelative = 'books/legacy/'.$bookId.'/files/'.$id.'.'.$format;

            if (isset($seenPaths[$destinationRelative])) {
                $this->blockers[] = "Duplicate destination path {$destinationRelative}.";

                continue;
            }

            $seenPaths[$destinationRelative] = true;

            $source = $this->inspectSourceFile($sourceRelative, 'book_file', $id, $bookId);

            if ($source === null) {
                continue;
            }

            $this->assets[] = [
                'kind' => 'book_file',
                'book_id' => $bookId,
                'file_id' => $id,
                'source' => $source['absolute'],
                'relative' => $destinationRelative,
                'size' => $source['size'],
                'sha256' => $source['sha256'],
            ];

            $files[] = [
                'id' => $id,
                'book_id' => $bookId,
                'original_name' => $fileName,
                'format' => $format,
                'path' => $destinationRelative,
                'download_count' => (int) $row['download'],
                'created_at' => $this->epochToUtc((int) $row['date'], "book_files.date for file {$id}"),
            ];
        }

        foreach ($this->expectedFormats as $format => $expected) {
            $actual = $formatCounts[$format] ?? 0;

            if ($actual !== $expected) {
                $this->blockers[] = "Format count mismatch for {$format}: expected {$expected}, found {$actual}.";
            }
        }

        foreach ($formatCounts as $format => $count) {
            if (! isset($this->expectedFormats[$format])) {
                $this->blockers[] = "Unexpected book file format {$format} ({$count} rows).";
            }
        }

        return $files;
    }

    /**
     * @param  array<int, int>  $bookDateById
     * @return list<array<string, mixed>>
     */
    private function buildBookImages(array $bookDateById): array
    {
        $images = [];
        $both = 0;
        $coverOnly = 0;
        $thumbnailOnly = 0;
        $neither = 0;

        foreach ($this->bookIds as $bookId) {
            $cover = $this->inspectOptionalCoverFile('bk'.$bookId.'/cover.jpg', 'cover', $bookId);
            $thumbnail = $this->inspectOptionalCoverFile('bk'.$bookId.'/coverthumb.jpg', 'thumbnail', $bookId);

            if ($cover !== null && $thumbnail !== null) {
                $both++;
                $bookDate = $bookDateById[$bookId] ?? 0;

                if ($bookDate <= 0) {
                    $this->blockers[] = "Covered book {$bookId} has no valid legacy books.date; refusing to invent a cover timestamp.";
                }

                // Owner-approved proxy: the legacy schema has no image
                // timestamp, so both image timestamps reuse the associated
                // book's validated legacy date. This is not the historical
                // image timestamp.
                $imageTimestamp = $this->epochToUtc($bookDate, "cover timestamp for book {$bookId}");

                $coverRelative = 'books/legacy/'.$bookId.'/cover.jpg';
                $thumbnailRelative = 'books/legacy/'.$bookId.'/coverthumb.jpg';

                $this->assets[] = [
                    'kind' => 'cover',
                    'book_id' => $bookId,
                    'source' => $cover['absolute'],
                    'relative' => $coverRelative,
                    'size' => $cover['size'],
                    'sha256' => $cover['sha256'],
                ];
                $this->assets[] = [
                    'kind' => 'thumbnail',
                    'book_id' => $bookId,
                    'source' => $thumbnail['absolute'],
                    'relative' => $thumbnailRelative,
                    'size' => $thumbnail['size'],
                    'sha256' => $thumbnail['sha256'],
                ];

                $images[] = [
                    'book_id' => $bookId,
                    'role' => 'cover',
                    'path' => $coverRelative,
                    'thumbnail_path' => $thumbnailRelative,
                    'alt_text' => null,
                    'sort_order' => 0,
                    'created_at' => $imageTimestamp,
                    'updated_at' => $imageTimestamp,
                ];
            } elseif ($cover !== null) {
                $coverOnly++;
                $this->blockers[] = "Book {$bookId} has cover.jpg without coverthumb.jpg.";
            } elseif ($thumbnail !== null) {
                $thumbnailOnly++;
                $this->blockers[] = "Book {$bookId} has coverthumb.jpg without cover.jpg.";
            } else {
                $neither++;
            }
        }

        if ($both !== $this->expectedCoverPairs) {
            $this->blockers[] = "Cover pair count mismatch: expected {$this->expectedCoverPairs}, found {$both}.";
        }

        if ($neither !== $this->expectedBooksWithoutCover) {
            $this->blockers[] = "Books without cover count mismatch: expected {$this->expectedBooksWithoutCover}, found {$neither}.";
        }

        if ($coverOnly > 0 || $thumbnailOnly > 0) {
            $this->exceptions[] = [
                'kind' => 'partial_cover_pairs',
                'cover_only' => $coverOnly,
                'thumbnail_only' => $thumbnailOnly,
            ];
        }

        $this->assertCoverFoldersMatchBooks();

        return $images;
    }

    /**
     * @return array{absolute: string, size: int, sha256: string}|null
     */
    private function inspectSourceFile(string $relative, string $kind, int $id, int $bookId): ?array
    {
        $root = realpath($this->assetSourceRoot);

        if ($root === false) {
            $this->blockers[] = 'Legacy asset root cannot be resolved.';

            return null;
        }

        $parts = explode('/', $relative);
        $current = $root;

        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                $this->blockers[] = "Unsafe {$kind} path component for row {$id}.";
                $this->exceptions[] = ['kind' => 'unsafe_asset_path', 'asset_kind' => $kind, 'id' => $id, 'book_id' => $bookId];

                return null;
            }

            $current .= '/'.$part;
            $stat = @lstat($current);

            if ($stat === false) {
                $this->blockers[] = "Missing {$kind} source for row {$id}.";
                $this->exceptions[] = ['kind' => 'missing_asset', 'asset_kind' => $kind, 'id' => $id, 'book_id' => $bookId, 'path' => $relative];

                return null;
            }

            if (is_link($current)) {
                $this->blockers[] = "Symlink encountered in {$kind} path for row {$id}.";
                $this->exceptions[] = ['kind' => 'symlink_asset', 'asset_kind' => $kind, 'id' => $id, 'book_id' => $bookId, 'path' => $relative];

                return null;
            }
        }

        $absolute = $root.'/'.$relative;

        if (! is_file($absolute)) {
            $this->blockers[] = "{$kind} source is not a regular file for row {$id}.";
            $this->exceptions[] = ['kind' => 'non_regular_asset', 'asset_kind' => $kind, 'id' => $id, 'book_id' => $bookId, 'path' => $relative];

            return null;
        }

        $real = realpath($absolute);

        if ($real === false || ! str_starts_with($real, $root.'/')) {
            $this->blockers[] = "{$kind} source escapes the legacy asset root for row {$id}.";

            return null;
        }

        $size = filesize($absolute);
        $sha256 = hash_file('sha256', $absolute);

        if ($size === false || $sha256 === false) {
            $this->blockers[] = "Could not inspect {$kind} source for row {$id}.";

            return null;
        }

        return ['absolute' => $absolute, 'size' => $size, 'sha256' => $sha256];
    }

    /**
     * @return array{absolute: string, size: int, sha256: string}|null
     */
    private function inspectOptionalCoverFile(string $relative, string $kind, int $bookId): ?array
    {
        $root = realpath($this->assetSourceRoot);

        if ($root === false) {
            $this->blockers[] = 'Legacy asset root cannot be resolved.';

            return null;
        }

        $absolute = $root.'/'.$relative;
        $stat = @lstat($absolute);

        if ($stat === false) {
            return null;
        }

        if (is_link($absolute)) {
            $this->blockers[] = "Symlink {$kind} for book {$bookId}.";
            $this->exceptions[] = ['kind' => 'symlink_cover', 'asset_kind' => $kind, 'book_id' => $bookId, 'path' => $relative];

            return null;
        }

        if (! is_file($absolute)) {
            $this->blockers[] = "{$kind} for book {$bookId} is not a regular file.";
            $this->exceptions[] = ['kind' => 'non_regular_cover', 'asset_kind' => $kind, 'book_id' => $bookId, 'path' => $relative];

            return null;
        }

        $size = filesize($absolute);
        $sha256 = hash_file('sha256', $absolute);

        if ($size === false || $sha256 === false) {
            $this->blockers[] = "Could not inspect {$kind} for book {$bookId}.";

            return null;
        }

        return ['absolute' => $absolute, 'size' => $size, 'sha256' => $sha256];
    }

    private function assertCoverFoldersMatchBooks(): void
    {
        $root = realpath($this->assetSourceRoot);

        if ($root === false) {
            return;
        }

        $entries = scandir($root);

        if ($entries === false) {
            $this->blockers[] = 'Could not list legacy asset root.';

            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $root.'/'.$entry;

            if (! is_dir($path) || is_link($path)) {
                continue;
            }

            if (! preg_match('/^bk([0-9]+)$/', $entry, $matches)) {
                $this->warnings[] = "Unexpected non-book directory in legacy asset root: {$entry}";

                continue;
            }

            $bookId = (int) $matches[1];

            if (! isset($this->bookIdSet[$bookId])) {
                $this->exceptions[] = [
                    'kind' => 'cover_folder_without_book',
                    'book_id' => $bookId,
                    'path' => $entry,
                    'cover' => is_file($path.'/cover.jpg') && ! is_link($path.'/cover.jpg'),
                    'thumbnail' => is_file($path.'/coverthumb.jpg') && ! is_link($path.'/coverthumb.jpg'),
                ];
            }
        }
    }

    private function assertNoDuplicateDestinations(): void
    {
        $seen = [];

        foreach ($this->assets as $asset) {
            $relative = $asset['relative'];

            if (isset($seen[$relative])) {
                $this->blockers[] = "Duplicate asset destination {$relative}.";
            }

            $seen[$relative] = true;
        }
    }

    private function isSafeBasename(string $name): bool
    {
        if ($name === '' || $name === '.' || $name === '..') {
            return false;
        }

        if (str_contains($name, '/') || str_contains($name, '\\')) {
            return false;
        }

        if (preg_match('/[\x00-\x1f\x7f]/', $name)) {
            return false;
        }

        if (strlen($name) > 255) {
            return false;
        }

        return basename($name) === $name;
    }

    private function slugify(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '-', $value) ?? '';
        $value = trim($value, '-');
        $value = preg_replace('/-+/u', '-', $value) ?? '';

        return $value === '' ? 'book' : $value;
    }

    private function epochToUtc(int $epoch, string $field): ?string
    {
        if ($epoch <= 0) {
            $this->warnings[] = "Unknown historical date for {$field}; stored as NULL.";

            return null;
        }

        return gmdate('Y-m-d H:i:s', $epoch);
    }
}
