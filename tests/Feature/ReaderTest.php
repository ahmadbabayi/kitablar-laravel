<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class ReaderTest extends TestCase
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

    public function test_book_page_offers_read_online_only_for_an_existing_epub(): void
    {
        $epubBook = $this->catalogBook(['title' => 'Readable EPUB', 'slug' => 'readable-epub']);
        $epubId = $this->catalogFile($epubBook, 'epub', 'books/legacy/'.$epubBook.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$epubBook.'/files/book.epub', $this->epubBytes());

        $this->get('/books/readable-epub')
            ->assertOk()
            ->assertSee('Read online')
            ->assertSee(route('books.reader.show', ['readable-epub', $epubId]), false);

        $pdfBook = $this->catalogBook(['title' => 'PDF Only', 'slug' => 'pdf-only-reader']);
        $this->catalogFile($pdfBook, 'pdf', 'books/legacy/'.$pdfBook.'/files/book.pdf');
        $this->storeAsset('books/legacy/'.$pdfBook.'/files/book.pdf', 'pdf-bytes');

        $this->get('/books/pdf-only-reader')
            ->assertOk()
            ->assertDontSee('Read online');

        $missingBook = $this->catalogBook(['title' => 'Missing EPUB', 'slug' => 'missing-epub']);
        $this->catalogFile($missingBook, 'epub', 'books/legacy/'.$missingBook.'/files/missing.epub');

        $this->get('/books/missing-epub')
            ->assertOk()
            ->assertDontSee('Read online');

        $draftBook = $this->catalogBook([
            'title' => 'Draft EPUB',
            'slug' => 'draft-epub',
            'status' => 'draft',
        ]);
        $this->catalogFile($draftBook, 'epub', 'books/legacy/'.$draftBook.'/files/draft.epub');
        $this->storeAsset('books/legacy/'.$draftBook.'/files/draft.epub', $this->epubBytes());

        $this->get('/books/draft-epub')->assertNotFound();
    }

    public function test_reader_shell_has_accessible_controls_sandbox_and_direction(): void
    {
        $languageId = $this->catalogLanguage('fa', 'Persian', 'rtl');
        $bookId = $this->catalogBook([
            'title' => 'Persian Reader',
            'slug' => 'persian-reader',
            'language_id' => $languageId,
        ]);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());

        $response = $this->get('/books/persian-reader/read/'.$fileId);

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSee('sandbox="allow-scripts"', false);
        $response->assertSee('aria-label="Previous page"', false);
        $response->assertSee('aria-label="Next page"', false);
        $response->assertSee('aria-live="polite"', false);
        $response->assertSee('Download EPUB');
        $response->assertSee(route('books.reader.frame', ['persian-reader', $fileId]), false);
        $response->assertDontSee('books/legacy', false);
        $response->assertDontSee('/storage/', false);
    }

    public function test_reader_frame_uses_signed_absolute_content_url_and_csp(): void
    {
        $bookId = $this->catalogBook(['title' => 'Frame Book', 'slug' => 'frame-book']);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());

        $response = $this->get('/books/frame-book/read/'.$fileId.'/frame');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'no-referrer');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);

        $response->assertSee('vendor/epub.min.js', false);
        $response->assertSee('vendor/jszip.min.js', false);
        $response->assertSee('reader.js', false);
        $response->assertSee('signature=', false);
        $response->assertSee('frame-book', false);
        $response->assertSee('epubUrl', false);
    }

    public function test_signed_content_route_serves_epub_with_safe_headers(): void
    {
        $bookId = $this->catalogBook(['title' => 'Content Book', 'slug' => 'content-book']);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $bytes = $this->epubBytes();
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $bytes);

        $url = URL::temporarySignedRoute('books.reader.content', now()->addMinutes(5), [
            'slug' => 'content-book',
            'file' => $fileId,
        ]);

        $response = $this->get($url);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/epub+zip');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_content_route_rejects_unsigned_or_tampered_urls(): void
    {
        $bookId = $this->catalogBook(['title' => 'Signed Book', 'slug' => 'signed-book']);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());

        $this->get('/books/signed-book/read/'.$fileId.'/content')->assertForbidden();

        $url = URL::temporarySignedRoute('books.reader.content', now()->addMinutes(5), [
            'slug' => 'signed-book',
            'file' => $fileId,
        ]);

        $this->get($url.'&signature=invalid')->assertForbidden();
    }

    public function test_reader_routes_enforce_publication_ownership_format_and_file_existence(): void
    {
        $draft = $this->catalogBook([
            'title' => 'Draft Reader',
            'slug' => 'draft-reader',
            'status' => 'draft',
        ]);
        $draftFile = $this->catalogFile($draft, 'epub', 'books/legacy/'.$draft.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$draft.'/files/book.epub', $this->epubBytes());

        $this->get('/books/draft-reader/read/'.$draftFile)->assertNotFound();
        $this->get('/books/draft-reader/read/'.$draftFile.'/frame')->assertNotFound();

        $deleted = $this->catalogBook(['title' => 'Deleted Reader', 'slug' => 'deleted-reader']);
        $deletedFile = $this->catalogFile($deleted, 'epub', 'books/legacy/'.$deleted.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$deleted.'/files/book.epub', $this->epubBytes());
        DB::table('books')->where('id', $deleted)->update(['deleted_at' => now()]);

        $this->get('/books/deleted-reader/read/'.$deletedFile)->assertNotFound();

        $first = $this->catalogBook(['title' => 'First Reader', 'slug' => 'first-reader']);
        $second = $this->catalogBook(['title' => 'Second Reader', 'slug' => 'second-reader']);
        $secondFile = $this->catalogFile($second, 'epub', 'books/legacy/'.$second.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$second.'/files/book.epub', $this->epubBytes());

        $this->get('/books/first-reader/read/'.$secondFile)->assertNotFound();

        $pdfBook = $this->catalogBook(['title' => 'PDF Reader', 'slug' => 'pdf-reader']);
        $pdfFile = $this->catalogFile($pdfBook, 'pdf', 'books/legacy/'.$pdfBook.'/files/book.pdf');
        $this->storeAsset('books/legacy/'.$pdfBook.'/files/book.pdf', 'pdf-bytes');

        $this->get('/books/pdf-reader/read/'.$pdfFile)->assertNotFound();

        $missingBook = $this->catalogBook(['title' => 'Missing Reader', 'slug' => 'missing-reader']);
        $missingFile = $this->catalogFile($missingBook, 'epub', 'books/legacy/'.$missingBook.'/files/missing.epub');

        $this->get('/books/missing-reader/read/'.$missingFile)->assertNotFound();
        $this->get('/books/missing-reader/read/'.$missingFile.'/frame')->assertNotFound();

        $url = URL::temporarySignedRoute('books.reader.content', now()->addMinutes(5), [
            'slug' => 'missing-reader',
            'file' => $missingFile,
        ]);

        $this->get($url)->assertNotFound();
    }

    public function test_reader_requests_do_not_change_legacy_counters(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Reader Counter',
            'slug' => 'reader-counter',
            'view_count' => 11,
        ]);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());
        DB::table('book_files')->where('id', $fileId)->update(['download_count' => 4]);

        $this->get('/books/reader-counter')->assertOk();
        $this->get('/books/reader-counter/read/'.$fileId)->assertOk();
        $this->get('/books/reader-counter/read/'.$fileId.'/frame')->assertOk();

        $url = URL::temporarySignedRoute('books.reader.content', now()->addMinutes(5), [
            'slug' => 'reader-counter',
            'file' => $fileId,
        ]);
        $this->get($url)->assertOk();

        $this->assertSame(11, (int) DB::table('books')->find($bookId)->view_count);
        $this->assertSame(4, (int) DB::table('book_files')->find($fileId)->download_count);
    }
}
