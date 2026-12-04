<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationLifecycleTest extends TestCase
{
    public function test_migrations_apply_and_roll_back_in_the_disposable_database(): void
    {
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();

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
            $this->assertTrue(Schema::hasTable($table), "Expected [{$table}] after migrating.");
        }

        $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();

        foreach ($tables as $table) {
            $this->assertFalse(Schema::hasTable($table), "Expected [{$table}] to be dropped after rollback.");
        }

        // Restore the schema so later tests in the same process start clean.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertTrue(Schema::hasTable('books'));
        $this->assertTrue(Schema::hasTable('users'));
    }
}
