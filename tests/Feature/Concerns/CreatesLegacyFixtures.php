<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use PDO;
use RuntimeException;

trait CreatesLegacyFixtures
{
    /** @var list<string> */
    private array $tempDirectories = [];

    protected function makeTempDirectory(string $prefix = 'kitablar-legacy-test'): string
    {
        $path = sys_get_temp_dir().'/'.$prefix.'-'.bin2hex(random_bytes(8));

        if (! mkdir($path, 0700, true)) {
            throw new RuntimeException("Could not create temp directory {$path}");
        }

        $this->tempDirectories[] = $path;

        return $path;
    }

    protected function removeTempDirectories(): void
    {
        foreach ($this->tempDirectories as $directory) {
            $this->removeTree($directory);
        }

        $this->tempDirectories = [];
    }

    protected function removeTree(string $path): void
    {
        if (! is_dir($path) || is_link($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isLink() || $file->isFile()) {
                @unlink($file->getPathname());
            } elseif ($file->isDir()) {
                @rmdir($file->getPathname());
            }
        }

        @rmdir($path);
    }

    protected function writeFile(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
            throw new RuntimeException("Could not create directory {$directory}");
        }

        file_put_contents($path, $contents);
    }

    /**
     * Build a small legacy reference database with the same table shapes as
     * database/old.sqlite.
     */
    protected function createLegacyReference(string $path): PDO
    {
        $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        $pdo->exec('CREATE TABLE authors (id INTEGER PRIMARY KEY AUTOINCREMENT, author TEXT NOT NULL DEFAULT \'0\')');
        $pdo->exec('CREATE TABLE tags (id INTEGER PRIMARY KEY AUTOINCREMENT, tag TEXT NOT NULL DEFAULT \'0\', language_id INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL DEFAULT \'\', email TEXT NOT NULL DEFAULT \'\', password TEXT NOT NULL DEFAULT \'\', avatar TEXT DEFAULT \'default.jpg\', created_at INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL DEFAULT 0, is_admin INTEGER NOT NULL DEFAULT 0, is_confirmed INTEGER NOT NULL DEFAULT 0, is_deleted INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE books (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, translator TEXT NOT NULL DEFAULT \'0\', language INTEGER NOT NULL DEFAULT 0, isbn TEXT NOT NULL DEFAULT \'0\', description TEXT, keywords TEXT, active INTEGER NOT NULL DEFAULT 0, allow_comments INTEGER NOT NULL DEFAULT 0, hits INTEGER NOT NULL DEFAULT 1, user_id INTEGER NOT NULL DEFAULT 1, date INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE book_author (book_id INTEGER NOT NULL, author_id INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE book_tag (book_id INTEGER NOT NULL, tag_id INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE book_files (id INTEGER PRIMARY KEY AUTOINCREMENT, book_id INTEGER NOT NULL, file_name TEXT NOT NULL DEFAULT \'0\', format TEXT NOT NULL DEFAULT \'0\', download INTEGER NOT NULL DEFAULT 0, date INTEGER NOT NULL DEFAULT 0)');

        $pdo->exec("INSERT INTO authors (id, author) VALUES (1, 'Author One')");

        $pdo->exec("INSERT INTO tags (id, tag, language_id) VALUES (1, 'Tag One', 1)");
        $pdo->exec("INSERT INTO tags (id, tag, language_id) VALUES (2, 'Tag Two', 0)");

        $pdo->exec("INSERT INTO users (id, username, email, password, avatar, created_at, updated_at, is_admin, is_confirmed, is_deleted) VALUES (5, 'user5', 'u5@example.test', 'secret-hash', 'default.jpg', 1609459200, 0, 0, 0, 0)");

        $pdo->exec("INSERT INTO books (id, title, translator, language, isbn, description, keywords, active, allow_comments, hits, user_id, date) VALUES (10, 'Alpha Kitab', '0', 1, '0', '', '', 1, 1, 5, 5, 1609459200)");
        $pdo->exec("INSERT INTO books (id, title, translator, language, isbn, description, keywords, active, allow_comments, hits, user_id, date) VALUES (11, 'Beta Kitab', 'Translator One', 6, '978-1', 'Desc', 'kw', 0, 0, 1, 5, 1609545600)");

        $pdo->exec('INSERT INTO book_author (book_id, author_id) VALUES (10, 1)');
        $pdo->exec('INSERT INTO book_tag (book_id, tag_id) VALUES (10, 1)');
        $pdo->exec('INSERT INTO book_tag (book_id, tag_id) VALUES (11, 2)');

        $pdo->exec("INSERT INTO book_files (id, book_id, file_name, format, download, date) VALUES (100, 10, 'alpha.pdf', 'pdf', 3, 1609459200)");
        $pdo->exec("INSERT INTO book_files (id, book_id, file_name, format, download, date) VALUES (101, 11, 'beta.exe', 'exe', 0, 1609545600)");

        return $pdo;
    }

    protected function createLegacyAssets(string $root): void
    {
        $this->writeFile($root.'/bk10/alpha.pdf', 'alpha-pdf-bytes');
        $this->writeFile($root.'/bk11/beta.exe', 'beta-exe-bytes');
        $this->writeFile($root.'/bk10/cover.jpg', 'cover-bytes');
        $this->writeFile($root.'/bk10/coverthumb.jpg', 'thumb-bytes');
    }
}
