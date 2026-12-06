<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class BookMediaTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_cover_and_thumbnail_are_served_from_private_disk_with_nosniff(): void
    {
        $bookId = $this->catalogBook(['title' => 'With Cover', 'slug' => 'with-cover']);

        $this->catalogCover($bookId);
        $this->storeAsset('books/legacy/'.$bookId.'/cover.png', $this->pngBytes());
        $this->storeAsset('books/legacy/'.$bookId.'/coverthumb.png', $this->pngBytes());

        foreach (['/books/with-cover/cover', '/books/with-cover/cover/thumbnail'] as $url) {
            $response = $this->get($url);

            $response->assertOk();
            $response->assertHeader('Content-Type', 'image/png');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('max-age=3600', $response->headers->get('Cache-Control'));
        }
    }

    public function test_missing_cover_file_returns_not_found(): void
    {
        $bookId = $this->catalogBook(['slug' => 'missing-cover-file']);

        $this->catalogCover($bookId);

        $this->get('/books/missing-cover-file/cover')->assertNotFound();
    }

    public function test_cover_path_outside_expected_book_directory_is_rejected(): void
    {
        $bookId = $this->catalogBook(['slug' => 'wrong-cover-dir']);

        $this->catalogCover($bookId, 'books/legacy/9999/cover.png');
        $this->storeAsset('books/legacy/9999/cover.png', $this->pngBytes());

        $this->get('/books/wrong-cover-dir/cover')->assertNotFound();
    }

    public function test_cover_traversal_and_absolute_paths_are_rejected(): void
    {
        $bookId = $this->catalogBook(['slug' => 'unsafe-cover']);

        $this->catalogCover($bookId, 'books/legacy/'.$bookId.'/../../secret.png');
        $this->storeAsset('secret.png', $this->pngBytes());

        $this->get('/books/unsafe-cover/cover')->assertNotFound();

        DB::table('book_images')->where('book_id', $bookId)->update([
            'path' => '/etc/passwd',
        ]);

        $this->get('/books/unsafe-cover/cover')->assertNotFound();
    }

    public function test_cover_symlink_escape_is_rejected(): void
    {
        $bookId = $this->catalogBook(['slug' => 'symlink-cover']);

        $this->catalogCover($bookId);
        $this->storeAsset('outside/cover.png', $this->pngBytes());

        $directory = Storage::disk('local')->path('books/legacy/'.$bookId);

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        symlink(Storage::disk('local')->path('outside/cover.png'), $directory.'/cover.png');

        $this->get('/books/symlink-cover/cover')->assertNotFound();
    }

    public function test_allowed_formats_download_as_attachments_with_safe_names(): void
    {
        $bookId = $this->catalogBook(['slug' => 'downloads']);

        $expectedMime = [
            'pdf' => 'application/pdf',
            'epub' => 'application/epub+zip',
            'doc' => 'application/msword',
            'txt' => 'text/plain; charset=UTF-8',
            'html' => 'application/octet-stream',
        ];

        foreach ($expectedMime as $format => $mime) {
            $path = 'books/legacy/'.$bookId.'/files/'.$format.'.'.$format;
            $this->storeAsset($path, $format.'-bytes');

            $fileId = $this->catalogFile(
                $bookId,
                $format,
                $path,
                $format === 'html' ? '../../evil "name".html' : 'book.'.$format
            );

            $response = $this->get('/books/downloads/files/'.$fileId);

            $response->assertOk();
            $response->assertHeader('Content-Type', $mime);
            $response->assertHeader('X-Content-Type-Options', 'nosniff');

            $disposition = $response->headers->get('Content-Disposition');

            $this->assertStringStartsWith('attachment', $disposition);
            $this->assertStringNotContainsString('..', $disposition);
            $this->assertStringContainsString('.'.$format, $disposition);

            if ($format === 'html') {
                $this->assertStringContainsString('evil', $disposition);
                $this->assertStringNotContainsString('text/html', $response->headers->get('Content-Type'));
            }
        }
    }

    public function test_blocked_formats_are_not_downloadable_and_not_linked(): void
    {
        $bookId = $this->catalogBook(['title' => 'Blocked', 'slug' => 'blocked']);

        $exePath = 'books/legacy/'.$bookId.'/files/app.exe';
        $apkPath = 'books/legacy/'.$bookId.'/files/app.apk';

        $this->storeAsset($exePath, 'exe-bytes');
        $this->storeAsset($apkPath, 'apk-bytes');

        $exeId = $this->catalogFile($bookId, 'exe', $exePath);
        $apkId = $this->catalogFile($bookId, 'apk', $apkPath);

        $this->get('/books/blocked/files/'.$exeId)->assertNotFound();
        $this->get('/books/blocked/files/'.$apkId)->assertNotFound();

        $page = $this->get('/books/blocked');

        $page->assertOk();
        $page->assertDontSee(route('books.files.download', ['blocked', $exeId]), false);
        $page->assertDontSee(route('books.files.download', ['blocked', $apkId]), false);
    }

    public function test_file_belonging_to_another_book_is_not_downloadable(): void
    {
        $firstBook = $this->catalogBook(['slug' => 'first-book']);
        $secondBook = $this->catalogBook(['slug' => 'second-book']);

        $path = 'books/legacy/'.$secondBook.'/files/other.pdf';
        $this->storeAsset($path, 'pdf-bytes');

        $fileId = $this->catalogFile($secondBook, 'pdf', $path);

        $this->get('/books/first-book/files/'.$fileId)->assertNotFound();
    }

    public function test_file_path_outside_expected_tree_is_rejected(): void
    {
        $bookId = $this->catalogBook(['slug' => 'unsafe-file']);
        $otherBook = $this->catalogBook(['slug' => 'other-book']);

        $otherPath = 'books/legacy/'.$otherBook.'/files/other.pdf';
        $this->storeAsset($otherPath, 'pdf-bytes');

        $fileId = $this->catalogFile($bookId, 'pdf', $otherPath);

        $this->get('/books/unsafe-file/files/'.$fileId)->assertNotFound();

        DB::table('book_files')->where('id', $fileId)->update([
            'path' => 'books/legacy/'.$bookId.'/files/../../../../etc/passwd',
        ]);

        $this->get('/books/unsafe-file/files/'.$fileId)->assertNotFound();

        DB::table('book_files')->where('id', $fileId)->update([
            'path' => '/etc/passwd',
        ]);

        $this->get('/books/unsafe-file/files/'.$fileId)->assertNotFound();
    }

    public function test_file_symlink_escape_is_rejected(): void
    {
        $bookId = $this->catalogBook(['slug' => 'symlink-file']);

        $this->storeAsset('outside/secret.pdf', 'secret-bytes');

        $directory = Storage::disk('local')->path('books/legacy/'.$bookId.'/files');

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        symlink(Storage::disk('local')->path('outside/secret.pdf'), $directory.'/link.pdf');

        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/link.pdf');

        $this->get('/books/symlink-file/files/'.$fileId)->assertNotFound();
    }

    public function test_missing_file_returns_not_found(): void
    {
        $bookId = $this->catalogBook(['slug' => 'missing-file']);

        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/missing.pdf');

        $this->get('/books/missing-file/files/'.$fileId)->assertNotFound();
    }

    public function test_draft_book_media_is_not_served(): void
    {
        $bookId = $this->catalogBook([
            'slug' => 'draft-media',
            'status' => 'draft',
        ]);

        $this->catalogCover($bookId);
        $this->storeAsset('books/legacy/'.$bookId.'/cover.png', $this->pngBytes());
        $this->storeAsset('books/legacy/'.$bookId.'/coverthumb.png', $this->pngBytes());

        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/draft.pdf');
        $this->storeAsset('books/legacy/'.$bookId.'/files/draft.pdf', 'pdf-bytes');

        $this->get('/books/draft-media/cover')->assertNotFound();
        $this->get('/books/draft-media/files/'.$fileId)->assertNotFound();
    }

    public function test_private_local_disk_is_not_exposed_by_a_storage_route(): void
    {
        $bookId = $this->catalogBook(['slug' => 'private-storage']);

        $this->storeAsset('books/legacy/'.$bookId.'/files/private.html', '<script>alert(1)</script>');

        $this->get('/storage/books/legacy/'.$bookId.'/files/private.html')->assertNotFound();
    }

    public function test_download_does_not_increment_legacy_counter(): void
    {
        $bookId = $this->catalogBook(['slug' => 'counter']);

        $path = 'books/legacy/'.$bookId.'/files/counter.pdf';
        $this->storeAsset($path, 'pdf-bytes');

        $fileId = $this->catalogFile($bookId, 'pdf', $path);

        DB::table('book_files')->where('id', $fileId)->update(['download_count' => 12]);

        $this->get('/books/counter/files/'.$fileId)->assertOk();

        $this->assertSame(12, (int) DB::table('book_files')->find($fileId)->download_count);
    }
}
