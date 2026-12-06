<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\LegacyMigration\LegacyImporter;
use App\Services\LegacyMigration\LegacyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Concerns\CreatesLegacyFixtures;
use Tests\TestCase;

class LegacyImporterTest extends TestCase
{
    use CreatesLegacyFixtures;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->removeTempDirectories();
        parent::tearDown();
    }

    public function test_test_connection_is_isolated_and_foreign_keys_are_enabled(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_imports_the_plan_and_verifies_counts_and_relationships(): void
    {
        [$plan, $root] = $this->plan();

        $counts = (new LegacyImporter(DB::connection(), $root, false))->import($plan);

        $this->assertSame(1, $counts['books']);
        $this->assertSame(1, DB::table('books')->count());
        $this->assertSame(1, DB::table('book_images')->where('role', 'cover')->count());
        $this->assertSame(2, DB::table('book_person')->count());
        $this->assertSame('alpha-kitab-10', DB::table('books')->value('slug'));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_rolls_back_when_the_imported_counts_do_not_match_the_plan(): void
    {
        [$plan, $root] = $this->plan(['books' => 2]);

        try {
            (new LegacyImporter(DB::connection(), $root, false))->import($plan);
            $this->fail('Expected the import to roll back.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('count mismatch', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('books')->count());
        $this->assertSame(0, DB::table('book_files')->count());
    }

    public function test_refuses_to_import_into_nonempty_target_tables(): void
    {
        [$plan, $root] = $this->plan();

        DB::table('users')->insert([
            'id' => 99,
            'username' => 'existing',
            'email' => 'existing@example.test',
        ]);

        try {
            (new LegacyImporter(DB::connection(), $root, false))->import($plan);
            $this->fail('Expected the import to be refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('users is not empty', $exception->getMessage());
        }

        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(0, DB::table('books')->count());
    }

    public function test_refuses_to_import_when_a_published_asset_is_missing(): void
    {
        [$plan, $root] = $this->plan();
        unlink($root.'/books/legacy/10/cover.jpg');

        try {
            (new LegacyImporter(DB::connection(), $root, false))->import($plan);
            $this->fail('Expected the import to be refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Published asset is missing', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('books')->count());
    }

    /**
     * @param  array<string, int>  $countOverrides
     * @return array{0: LegacyPlan, 1: string}
     */
    private function plan(array $countOverrides = []): array
    {
        $root = $this->makeTempDirectory();
        $this->writeFile($root.'/books/legacy/10/files/100.pdf', 'pdf-bytes');
        $this->writeFile($root.'/books/legacy/10/cover.jpg', 'cover-bytes');
        $this->writeFile($root.'/books/legacy/10/coverthumb.jpg', 'thumb-bytes');

        $assets = [
            $this->asset($root, 'books/legacy/10/files/100.pdf', 'book_file', 100),
            $this->asset($root, 'books/legacy/10/cover.jpg', 'cover', null),
            $this->asset($root, 'books/legacy/10/coverthumb.jpg', 'thumbnail', null),
        ];

        $counts = array_merge([
            'languages' => 1,
            'users' => 1,
            'people' => 2,
            'books' => 1,
            'book_person' => 2,
            'tags' => 1,
            'book_tag' => 1,
            'book_files' => 1,
            'book_images' => 1,
            'assets' => 3,
        ], $countOverrides);

        $plan = new LegacyPlan(
            referencePath: $root.'/old.sqlite',
            referenceSha256: str_repeat('a', 64),
            assetSourceRoot: $root.'/source',
            localDiskRoot: $root,
            languages: [[
                'id' => 1,
                'code' => 'az-Arab',
                'label' => 'Azerbaijani (Arabic script)',
                'direction' => 'rtl',
            ]],
            users: [[
                'id' => 5,
                'username' => 'user5',
                'email' => 'u5@example.test',
                'password' => null,
                'role' => 'member',
                'email_verified_at' => null,
                'remember_token' => null,
                'deleted_at' => null,
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => null,
            ]],
            people: [
                ['id' => 1, 'name' => 'Author One'],
                ['id' => 2, 'name' => 'Translator One'],
            ],
            books: [[
                'id' => 10,
                'title' => 'Alpha Kitab',
                'slug' => 'alpha-kitab-10',
                'language_id' => 1,
                'created_by_user_id' => 5,
                'isbn' => null,
                'description' => '',
                'keywords' => '',
                'status' => 'published',
                'allow_comments' => 1,
                'view_count' => 5,
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => null,
            ]],
            bookPerson: [
                ['book_id' => 10, 'person_id' => 1, 'role' => 'author', 'sort_order' => 0],
                ['book_id' => 10, 'person_id' => 2, 'role' => 'translator', 'sort_order' => 0],
            ],
            tags: [['id' => 1, 'name' => 'Tag One', 'language_id' => 1]],
            bookTag: [['book_id' => 10, 'tag_id' => 1]],
            bookFiles: [[
                'id' => 100,
                'book_id' => 10,
                'original_name' => 'alpha.pdf',
                'format' => 'pdf',
                'path' => 'books/legacy/10/files/100.pdf',
                'download_count' => 3,
                'created_at' => '2021-01-01 00:00:00',
            ]],
            bookImages: [[
                'book_id' => 10,
                'role' => 'cover',
                'path' => 'books/legacy/10/cover.jpg',
                'thumbnail_path' => 'books/legacy/10/coverthumb.jpg',
                'alt_text' => null,
                'sort_order' => 0,
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]],
            assets: $assets,
            counts: $counts,
            exceptions: [],
            warnings: [],
            blockers: [],
        );

        return [$plan, $root];
    }

    /**
     * @return array<string, mixed>
     */
    private function asset(string $root, string $relative, string $kind, ?int $fileId): array
    {
        $path = $root.'/'.$relative;

        return [
            'kind' => $kind,
            'book_id' => 10,
            'file_id' => $fileId,
            'source' => $path,
            'relative' => $relative,
            'size' => filesize($path),
            'sha256' => hash_file('sha256', $path),
        ];
    }
}
