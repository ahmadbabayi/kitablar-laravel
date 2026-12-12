<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CatalogueTest extends TestCase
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

    public function test_catalogue_lists_only_published_books_with_pagination(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->catalogBook([
                'title' => sprintf('Title %02d', $i),
                'slug' => 'title-'.$i,
            ]);
        }

        $this->catalogBook([
            'title' => 'Draft Secret',
            'slug' => 'draft-secret',
            'status' => 'draft',
        ]);

        $first = $this->get('/books');

        $first->assertOk();
        $first->assertSee('Title 01');
        $first->assertSee('Title 24');
        $first->assertDontSee('Title 25');
        $first->assertDontSee('Draft Secret');

        $second = $this->get('/books?page=2');

        $second->assertOk();
        $second->assertSee('Title 25');
        $second->assertDontSee('Title 01');
    }

    public function test_catalogue_ordering_is_stable_for_equal_titles(): void
    {
        $firstId = $this->catalogBook(['title' => 'Same Title', 'slug' => 'same-one']);
        $secondId = $this->catalogBook(['title' => 'Same Title', 'slug' => 'same-two']);

        $response = $this->get('/books');

        $response->assertOk();

        $ids = $response->viewData('books')->getCollection()->pluck('id')->all();

        $this->assertSame([$firstId, $secondId], $ids);
    }

    public function test_draft_and_unknown_books_return_not_found(): void
    {
        $this->catalogBook([
            'title' => 'Hidden Draft',
            'slug' => 'hidden-draft',
            'status' => 'draft',
        ]);

        $this->get('/books/hidden-draft')->assertNotFound();
        $this->get('/books/does-not-exist')->assertNotFound();
    }

    public function test_book_page_renders_unicode_slug_metadata_and_escaped_legacy_text(): void
    {
        $languageId = $this->catalogLanguage('az-Arab', 'Azərbaycanca (ərəb əlifbası)', 'rtl');
        $bookId = $this->catalogBook([
            'title' => 'Kitab — Üçün',
            'slug' => 'kitab-üçün-ən',
            'language_id' => $languageId,
            'description' => "<script>alert('x')</script>\nİkinci sətir",
            'isbn' => '978-000',
        ]);

        $author = $this->catalogPerson('Müəllif Adı');
        $translator = $this->catalogPerson('Tərcüməçi Adı');
        $tag = $this->catalogTag('Etiket Adı');

        $this->attachAuthor($bookId, $author);
        $this->attachTranslator($bookId, $translator);
        $this->attachTag($bookId, $tag);

        $pdfId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/pdf.pdf', 'kitab.pdf');
        $htmlId = $this->catalogFile($bookId, 'html', 'books/legacy/'.$bookId.'/files/html.html', 'kitab.html');
        $exeId = $this->catalogFile($bookId, 'exe', 'books/legacy/'.$bookId.'/files/exe.exe', 'kitab.exe');

        $response = $this->get('/books/kitab-üçün-ən');

        $response->assertOk();
        $response->assertSee('Kitab — Üçün');
        $response->assertSee('Müəllif Adı');
        $response->assertSee('Tərcüməçi Adı');
        $response->assertSee('Etiket Adı');
        $response->assertSee('Azərbaycanca (ərəb əlifbası)');
        $response->assertSee('dir="rtl"', false);
        $response->assertSee('lang="az-Arab"', false);
        $response->assertSee('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', false);
        $response->assertDontSee("<script>alert('x')</script>", false);

        $response->assertSee(route('books.files.download', ['kitab-üçün-ən', $pdfId]), false);
        $response->assertSee(route('books.files.download', ['kitab-üçün-ən', $htmlId]), false);
        $response->assertDontSee(route('books.files.download', ['kitab-üçün-ən', $exeId]), false);
    }

    public function test_unknown_language_falls_back_to_ltr_and_english(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'No Language',
            'slug' => 'no-language',
            'language_id' => null,
        ]);

        $response = $this->get('/books/no-language');

        $response->assertOk();
        $response->assertSee('dir="ltr"', false);
        $response->assertSee('lang="en"', false);
    }

    public function test_book_without_cover_renders_placeholder_and_cover_route_returns_not_found(): void
    {
        $this->catalogBook([
            'title' => 'No Cover',
            'slug' => 'no-cover',
        ]);

        $this->get('/books/no-cover')
            ->assertOk()
            ->assertSee('No cover available');

        $this->get('/books/no-cover/cover')->assertNotFound();
        $this->get('/books/no-cover/cover/thumbnail')->assertNotFound();
    }

    public function test_catalogue_requests_do_not_write_to_the_database(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Read Only',
            'slug' => 'read-only',
            'view_count' => 7,
        ]);

        $this->catalogCover($bookId);
        $this->storeAsset('books/legacy/'.$bookId.'/cover.png', $this->pngBytes());
        $this->storeAsset('books/legacy/'.$bookId.'/coverthumb.png', $this->pngBytes());

        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/read.pdf');
        $this->storeAsset('books/legacy/'.$bookId.'/files/read.pdf', 'pdf-bytes');

        $this->get('/books')->assertOk();
        $this->get('/books/read-only')->assertOk();
        $this->get('/books/read-only/cover')->assertOk();
        $this->get('/books/read-only/files/'.$fileId)->assertOk();

        $book = DB::table('books')->find($bookId);
        $file = DB::table('book_files')->find($fileId);

        $this->assertSame(7, (int) $book->view_count);
        $this->assertSame(0, (int) $file->download_count);
    }
}
