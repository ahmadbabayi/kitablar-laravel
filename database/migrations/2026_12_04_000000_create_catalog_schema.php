<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE languages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    direction TEXT NOT NULL CHECK (direction IN ('rtl', 'ltr'))
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE books (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    language_id INTEGER NULL REFERENCES languages (id) ON DELETE RESTRICT,
    created_by_user_id INTEGER NULL REFERENCES users (id) ON DELETE SET NULL,
    isbn TEXT NULL,
    description TEXT NULL,
    keywords TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'published')),
    allow_comments INTEGER NOT NULL DEFAULT 0 CHECK (allow_comments IN (0, 1)),
    view_count INTEGER NOT NULL DEFAULT 0 CHECK (typeof(view_count) = 'integer' AND view_count >= 0),
    created_at datetime NULL,
    updated_at datetime NULL
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE people (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE book_person (
    book_id INTEGER NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    person_id INTEGER NOT NULL REFERENCES people (id) ON DELETE CASCADE,
    role TEXT NOT NULL CHECK (role IN ('author', 'translator')),
    sort_order INTEGER NOT NULL DEFAULT 0 CHECK (typeof(sort_order) = 'integer' AND sort_order >= 0),
    PRIMARY KEY (book_id, person_id, role)
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    language_id INTEGER NULL REFERENCES languages (id) ON DELETE RESTRICT
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE book_tag (
    book_id INTEGER NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    tag_id INTEGER NOT NULL REFERENCES tags (id) ON DELETE CASCADE,
    PRIMARY KEY (book_id, tag_id)
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE book_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    book_id INTEGER NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    original_name TEXT NOT NULL,
    format TEXT NOT NULL,
    path TEXT NOT NULL UNIQUE,
    download_count INTEGER NOT NULL DEFAULT 0 CHECK (typeof(download_count) = 'integer' AND download_count >= 0),
    created_at datetime NULL
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE book_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    book_id INTEGER NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    role TEXT NOT NULL CHECK (role IN ('cover', 'gallery')),
    path TEXT NOT NULL,
    thumbnail_path TEXT NULL,
    alt_text TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0 CHECK (typeof(sort_order) = 'integer' AND sort_order >= 0),
    created_at datetime NOT NULL,
    updated_at datetime NOT NULL
)
SQL);

        // A book may have at most one primary cover but any number of
        // gallery images, and a book may have no cover at all.
        DB::statement(<<<'SQL'
CREATE UNIQUE INDEX book_images_one_cover_per_book
    ON book_images (book_id)
    WHERE role = 'cover'
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    book_id INTEGER NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    user_id INTEGER NULL REFERENCES users (id) ON DELETE SET NULL,
    author_name TEXT NOT NULL,
    title TEXT NULL,
    body TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
    created_at datetime NULL,
    updated_at datetime NULL
)
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE contact_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL REFERENCES users (id) ON DELETE SET NULL,
    sender_name TEXT NULL,
    email TEXT NULL,
    phone TEXT NULL,
    body TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'unread' CHECK (status IN ('unread', 'read', 'archived')),
    read_at datetime NULL,
    created_at datetime NULL,
    updated_at datetime NULL
)
SQL);

        DB::statement('CREATE INDEX books_language_status_index ON books (language_id, status)');
        DB::statement('CREATE INDEX books_status_index ON books (status)');
        DB::statement('CREATE INDEX book_person_person_id_index ON book_person (person_id)');
        DB::statement('CREATE INDEX book_tag_tag_id_index ON book_tag (tag_id)');
        DB::statement('CREATE INDEX book_files_book_id_index ON book_files (book_id)');
        DB::statement('CREATE INDEX comments_book_status_created_at_index ON comments (book_id, status, created_at)');
        DB::statement('CREATE INDEX book_images_book_role_sort_id_index ON book_images (book_id, role, sort_order, id)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('book_images');
        Schema::dropIfExists('book_files');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('book_tag');
        Schema::dropIfExists('book_person');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('books');
        Schema::dropIfExists('people');
        Schema::dropIfExists('languages');
    }
};
