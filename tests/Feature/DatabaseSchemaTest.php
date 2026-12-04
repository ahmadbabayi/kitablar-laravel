<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_migrations_create_all_tables_and_enable_foreign_keys(): void
    {
        $tables = [
            'users',
            'password_reset_tokens',
            'sessions',
            'languages',
            'books',
            'people',
            'book_person',
            'tags',
            'book_tag',
            'book_files',
            'book_images',
            'comments',
            'contact_messages',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }

        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_book_defaults_when_allow_comments_is_not_given(): void
    {
        $bookId = $this->book(['title' => 'Defaults']);

        $book = DB::table('books')->find($bookId);

        $this->assertSame(0, (int) $book->allow_comments);
        $this->assertSame('draft', $book->status);
        $this->assertSame(0, (int) $book->view_count);
        $this->assertNull($book->language_id);
        $this->assertNull($book->created_by_user_id);
    }

    public function test_comment_and_contact_message_default_statuses(): void
    {
        $bookId = $this->book();

        $commentId = (int) DB::table('comments')->insertGetId([
            'book_id' => $bookId,
            'author_name' => 'Reader',
            'body' => 'Hello',
        ]);

        $messageId = (int) DB::table('contact_messages')->insertGetId([
            'body' => 'Hello',
        ]);

        $this->assertSame('pending', DB::table('comments')->find($commentId)->status);
        $this->assertSame('unread', DB::table('contact_messages')->find($messageId)->status);
    }

    public function test_one_cover_per_book_and_multiple_gallery_images(): void
    {
        $bookId = $this->book();

        $this->image($bookId, 'cover', ['path' => 'books/1/cover.jpg']);

        $this->assertQueryFails(fn () => $this->image($bookId, 'cover', ['path' => 'books/1/cover-2.jpg']));

        $this->image($bookId, 'gallery', ['path' => 'books/1/gallery-1.jpg']);
        $this->image($bookId, 'gallery', ['path' => 'books/1/gallery-2.jpg']);

        $this->assertSame(2, DB::table('book_images')->where('book_id', $bookId)->where('role', 'gallery')->count());

        $bookWithoutCover = $this->book();
        $this->assertSame(0, DB::table('book_images')->where('book_id', $bookWithoutCover)->count());
    }

    public function test_book_person_roles_and_unique_pivot_keys(): void
    {
        $bookId = $this->book();
        $personId = $this->person('Shared Name');

        DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'author',
            'sort_order' => 0,
        ]);
        DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'translator',
            'sort_order' => 1,
        ]);

        $this->assertSame(2, DB::table('book_person')->count());

        $this->assertQueryFails(fn () => DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'author',
        ]));

        $this->assertQueryFails(fn () => DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'editor',
        ]));

        $freshPersonId = $this->person('Negative Sort');

        $this->assertCheckConstraintFails(fn () => DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $freshPersonId,
            'role' => 'author',
            'sort_order' => -1,
        ]));
    }

    public function test_book_tag_pivot_rejects_duplicates(): void
    {
        $bookId = $this->book();
        $tagId = $this->tag();

        DB::table('book_tag')->insert(['book_id' => $bookId, 'tag_id' => $tagId]);

        $this->assertQueryFails(fn () => DB::table('book_tag')->insert([
            'book_id' => $bookId,
            'tag_id' => $tagId,
        ]));
    }

    public function test_username_and_email_are_ascii_case_insensitively_unique(): void
    {
        $this->user(['username' => 'Alice', 'email' => 'User@Example.com']);

        $this->assertQueryFails(fn () => $this->user(['username' => 'alice', 'email' => 'other@example.com']));
        $this->assertQueryFails(fn () => $this->user(['username' => 'Bob', 'email' => 'user@example.com']));

        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_multiple_null_emails_and_nullable_legacy_passwords_are_allowed(): void
    {
        $this->user(['username' => 'legacy-one', 'email' => null, 'password' => null]);
        $this->user(['username' => 'legacy-two', 'email' => null, 'password' => null]);

        $this->assertSame(2, DB::table('users')->whereNull('email')->count());
        $this->assertSame(2, DB::table('users')->whereNull('password')->count());
    }

    public function test_invalid_statuses_and_counters_are_rejected(): void
    {
        $bookId = $this->book();
        $personId = $this->person();

        $this->assertQueryFails(fn () => $this->book(['status' => 'archived']));
        $this->assertCheckConstraintFails(fn () => $this->book(['view_count' => -1]));
        $this->assertQueryFails(fn () => $this->book(['allow_comments' => 2]));

        $this->assertQueryFails(fn () => DB::table('comments')->insert([
            'book_id' => $bookId,
            'author_name' => 'Reader',
            'body' => 'Body',
            'status' => 'spam',
        ]));

        $this->assertQueryFails(fn () => DB::table('contact_messages')->insert([
            'body' => 'Body',
            'status' => 'deleted',
        ]));

        $this->assertQueryFails(fn () => $this->image($bookId, 'hero', ['path' => 'books/1/hero.jpg']));
        $this->assertCheckConstraintFails(fn () => $this->image($bookId, 'gallery', ['path' => 'books/1/g.jpg', 'sort_order' => -1]));

        $this->assertCheckConstraintFails(fn () => DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'author',
            'sort_order' => -1,
        ]));

        $this->assertQueryFails(fn () => DB::table('languages')->insert([
            'code' => 'bad',
            'label' => 'Bad',
            'direction' => 'up',
        ]));

        $this->assertQueryFails(fn () => DB::table('users')->insert([
            'username' => 'owner',
            'role' => 'owner',
        ]));

        $this->assertCheckConstraintFails(fn () => DB::table('book_files')->insert([
            'book_id' => $bookId,
            'original_name' => 'file.pdf',
            'format' => 'pdf',
            'path' => 'books/1/file.pdf',
            'download_count' => -1,
        ]));
    }

    public function test_counter_columns_require_non_negative_integers(): void
    {
        $bookId = $this->book();

        foreach (['abc', 1.5] as $invalid) {
            $this->assertCheckConstraintFails(fn () => $this->book(['view_count' => $invalid]));
        }

        foreach ([['abc', 'text'], [1.5, 'float']] as [$invalid, $suffix]) {
            $this->assertCheckConstraintFails(fn () => DB::table('book_files')->insert([
                'book_id' => $bookId,
                'original_name' => 'counter-'.$suffix.'.pdf',
                'format' => 'pdf',
                'path' => 'books/'.$bookId.'/counter-'.$suffix.'.pdf',
                'download_count' => $invalid,
            ]));
        }

        foreach ([['abc', 'text'], [1.5, 'float']] as [$invalid, $suffix]) {
            $this->assertCheckConstraintFails(fn () => DB::table('book_person')->insert([
                'book_id' => $bookId,
                'person_id' => $this->person('Counter '.$suffix),
                'role' => 'author',
                'sort_order' => $invalid,
            ]));
        }

        foreach ([['abc', 'text'], [1.5, 'float']] as [$invalid, $suffix]) {
            $this->assertCheckConstraintFails(fn () => $this->image($bookId, 'gallery', [
                'path' => 'books/'.$bookId.'/counter-'.$suffix.'.jpg',
                'sort_order' => $invalid,
            ]));
        }
    }

    public function test_unique_constraints_and_non_unique_columns(): void
    {
        $this->book(['isbn' => '978-1']);
        $this->book(['isbn' => '978-1']);

        $this->person('Same Name');
        $this->person('Same Name');

        $this->tag('Same Tag');
        $this->tag('Same Tag');

        $this->assertSame(2, DB::table('books')->where('isbn', '978-1')->count());
        $this->assertSame(2, DB::table('people')->where('name', 'Same Name')->count());
        $this->assertSame(2, DB::table('tags')->where('name', 'Same Tag')->count());

        $bookId = $this->book(['slug' => 'unique-slug']);

        $this->assertQueryFails(fn () => $this->book(['slug' => 'unique-slug']));

        $this->language('az');
        $this->assertQueryFails(fn () => $this->language('az'));

        DB::table('book_files')->insert([
            'book_id' => $bookId,
            'original_name' => 'one.pdf',
            'format' => 'pdf',
            'path' => 'books/1/one.pdf',
        ]);

        $this->assertQueryFails(fn () => DB::table('book_files')->insert([
            'book_id' => $bookId,
            'original_name' => 'two.pdf',
            'format' => 'pdf',
            'path' => 'books/1/one.pdf',
        ]));
    }

    public function test_deleting_a_book_cascades_to_dependent_rows(): void
    {
        $bookId = $this->book();
        $personId = $this->person();
        $tagId = $this->tag();

        DB::table('book_person')->insert(['book_id' => $bookId, 'person_id' => $personId, 'role' => 'author']);
        DB::table('book_tag')->insert(['book_id' => $bookId, 'tag_id' => $tagId]);
        $this->file($bookId);
        $this->image($bookId);
        $this->comment($bookId);

        DB::table('books')->where('id', $bookId)->delete();

        $this->assertSame(0, DB::table('book_person')->where('book_id', $bookId)->count());
        $this->assertSame(0, DB::table('book_tag')->where('book_id', $bookId)->count());
        $this->assertSame(0, DB::table('book_files')->where('book_id', $bookId)->count());
        $this->assertSame(0, DB::table('book_images')->where('book_id', $bookId)->count());
        $this->assertSame(0, DB::table('comments')->where('book_id', $bookId)->count());
        $this->assertNull(DB::table('books')->find($bookId));
    }

    public function test_deleting_a_person_or_tag_removes_only_its_pivot_rows(): void
    {
        $bookId = $this->book();
        $personId = $this->person();
        $tagId = $this->tag();

        DB::table('book_person')->insert(['book_id' => $bookId, 'person_id' => $personId, 'role' => 'author']);
        DB::table('book_tag')->insert(['book_id' => $bookId, 'tag_id' => $tagId]);

        DB::table('people')->where('id', $personId)->delete();

        $this->assertSame(0, DB::table('book_person')->count());
        $this->assertSame(1, DB::table('book_tag')->count());

        DB::table('tags')->where('id', $tagId)->delete();

        $this->assertSame(0, DB::table('book_tag')->count());
        $this->assertNotNull(DB::table('books')->find($bookId));
    }

    public function test_deleting_a_user_nulls_references_without_deleting_rows(): void
    {
        $userId = $this->user(['username' => 'editor']);
        $bookId = $this->book(['created_by_user_id' => $userId]);
        $commentId = $this->comment($bookId, ['user_id' => $userId]);

        $messageId = (int) DB::table('contact_messages')->insertGetId([
            'user_id' => $userId,
            'body' => 'Message',
        ]);

        DB::table('users')->where('id', $userId)->delete();

        $this->assertNull(DB::table('books')->find($bookId)->created_by_user_id);
        $this->assertNull(DB::table('comments')->find($commentId)->user_id);
        $this->assertNull(DB::table('contact_messages')->find($messageId)->user_id);
        $this->assertNotNull(DB::table('books')->find($bookId));
        $this->assertNotNull(DB::table('comments')->find($commentId));
        $this->assertNotNull(DB::table('contact_messages')->find($messageId));
    }

    public function test_deleting_a_referenced_language_is_restricted(): void
    {
        $bookLanguage = $this->language('az');
        $this->book(['language_id' => $bookLanguage]);

        $this->assertQueryFails(fn () => DB::table('languages')->where('id', $bookLanguage)->delete());

        $tagLanguage = $this->language('tr');
        $this->tag('Tag', $tagLanguage);

        $this->assertQueryFails(fn () => DB::table('languages')->where('id', $tagLanguage)->delete());

        $unusedLanguage = $this->language('en');
        $this->assertSame(1, DB::table('languages')->where('id', $unusedLanguage)->delete());
    }

    public function test_required_indexes_exist(): void
    {
        $indexes = [
            'books_language_status_index',
            'books_status_index',
            'book_person_person_id_index',
            'book_tag_tag_id_index',
            'book_files_book_id_index',
            'comments_book_status_created_at_index',
            'book_images_book_role_sort_id_index',
            'book_images_one_cover_per_book',
        ];

        foreach ($indexes as $index) {
            $row = DB::selectOne(
                "SELECT name, sql FROM sqlite_master WHERE type = 'index' AND name = ?",
                [$index]
            );

            $this->assertNotNull($row, "Expected index [{$index}] to exist.");
        }

        $partial = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'index' AND name = 'book_images_one_cover_per_book'"
        );

        $this->assertStringContainsString("WHERE role = 'cover'", $partial->sql);
    }

    private function language(string $code = 'az', string $direction = 'ltr'): int
    {
        return (int) DB::table('languages')->insertGetId([
            'code' => $code,
            'label' => strtoupper($code),
            'direction' => $direction,
        ]);
    }

    private function user(array $overrides = []): int
    {
        return (int) DB::table('users')->insertGetId(array_merge([
            'username' => 'user-'.(++$this->sequence),
            'email' => null,
            'password' => null,
        ], $overrides));
    }

    private function book(array $overrides = []): int
    {
        return (int) DB::table('books')->insertGetId(array_merge([
            'title' => 'Book',
            'slug' => 'book-'.(++$this->sequence),
        ], $overrides));
    }

    private function person(string $name = 'Person'): int
    {
        return (int) DB::table('people')->insertGetId(['name' => $name]);
    }

    private function tag(string $name = 'Tag', ?int $languageId = null): int
    {
        return (int) DB::table('tags')->insertGetId([
            'name' => $name,
            'language_id' => $languageId,
        ]);
    }

    private function file(int $bookId, ?string $path = null): int
    {
        return (int) DB::table('book_files')->insertGetId([
            'book_id' => $bookId,
            'original_name' => 'file.pdf',
            'format' => 'pdf',
            'path' => $path ?? 'books/'.$bookId.'/file.pdf',
        ]);
    }

    private function image(int $bookId, string $role = 'cover', array $overrides = []): int
    {
        $now = now()->toDateTimeString();

        return (int) DB::table('book_images')->insertGetId(array_merge([
            'book_id' => $bookId,
            'role' => $role,
            'path' => 'books/'.$bookId.'/'.$role.'.jpg',
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));
    }

    private function comment(int $bookId, array $overrides = []): int
    {
        return (int) DB::table('comments')->insertGetId(array_merge([
            'book_id' => $bookId,
            'author_name' => 'Reader',
            'body' => 'Body',
        ], $overrides));
    }

    private function assertQueryFails(callable $callback): void
    {
        try {
            $callback();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected the database to reject the statement.');
    }

    private function assertCheckConstraintFails(callable $callback): void
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            $this->assertStringContainsString('CHECK constraint failed', $exception->getMessage());

            return;
        }

        $this->fail('Expected a CHECK constraint failure.');
    }
}
