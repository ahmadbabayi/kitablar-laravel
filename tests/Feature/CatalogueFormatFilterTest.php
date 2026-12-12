<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CatalogueFormatFilterTest extends TestCase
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

    public function test_format_selector_is_labelled_and_only_offers_public_formats(): void
    {
        $this->catalogBook(['title' => 'Format Book', 'slug' => 'format-book']);

        $response = $this->get('/books');

        $response->assertOk();
        $response->assertSee('for="catalogue-format"', false);
        $response->assertSee('id="catalogue-format"', false);
        $response->assertSee('name="format"', false);
        $response->assertSee('All formats');
        $response->assertSee('value="pdf"', false);
        $response->assertSee('value="epub"', false);
        $response->assertSee('value="doc"', false);
        $response->assertSee('value="txt"', false);
        $response->assertSee('value="html"', false);
        $response->assertDontSee('value="exe"', false);
        $response->assertDontSee('value="apk"', false);
        $response->assertDontSee('EXE');
        $response->assertDontSee('APK');
    }

    public function test_search_language_and_format_filters_are_combined_with_and(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');

        $match = $this->catalogBook([
            'title' => 'Shared Match',
            'slug' => 'shared-match',
            'language_id' => $azArab,
        ]);
        $this->catalogFile($match, 'pdf');

        $wrongFormat = $this->catalogBook([
            'title' => 'Shared Match',
            'slug' => 'wrong-format',
            'language_id' => $azArab,
        ]);
        $this->catalogFile($wrongFormat, 'epub');

        $wrongLanguage = $this->catalogBook([
            'title' => 'Shared Match',
            'slug' => 'wrong-language',
            'language_id' => $azLatn,
        ]);
        $this->catalogFile($wrongLanguage, 'pdf');

        $wrongTitle = $this->catalogBook([
            'title' => 'Other Book',
            'slug' => 'other-book',
            'language_id' => $azArab,
        ]);
        $this->catalogFile($wrongTitle, 'pdf');

        $response = $this->get('/books?q=Shared&lang=az-Arab&format=pdf');

        $response->assertOk();
        $response->assertSee('Shared Match');
        $response->assertDontSee('Other Book');
        $response->assertSee('value="az-Arab" selected', false);
        $response->assertSee('value="pdf" selected', false);
        $this->assertSame(1, $response->viewData('books')->total());
        $this->assertSame('shared-match', $response->viewData('books')->first()->slug);
    }

    public function test_a_book_with_several_matching_files_appears_only_once(): void
    {
        $bookId = $this->catalogBook(['title' => 'Many Files', 'slug' => 'many-files']);
        $this->catalogFile($bookId, 'pdf');
        $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/second.pdf');
        $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/third.pdf');

        $response = $this->get('/books?format=pdf');

        $response->assertOk();
        $this->assertSame(1, $response->viewData('books')->total());
        $this->assertSame(1, $response->viewData('books')->getCollection()->count());
    }

    public function test_format_matching_is_case_insensitive_and_uses_eligible_formats_only(): void
    {
        $pdfBook = $this->catalogBook(['title' => 'PDF Book', 'slug' => 'pdf-book']);
        $this->catalogFile($pdfBook, 'PDF');

        $exeBook = $this->catalogBook(['title' => 'EXE Book', 'slug' => 'exe-book']);
        $this->catalogFile($exeBook, 'exe');

        $apkBook = $this->catalogBook(['title' => 'APK Book', 'slug' => 'apk-book']);
        $this->catalogFile($apkBook, 'apk');

        $response = $this->get('/books?format=PDF');

        $response->assertOk();
        $response->assertSee('PDF Book');
        $response->assertDontSee('EXE Book');
        $response->assertDontSee('APK Book');
        $this->assertSame(1, $response->viewData('books')->total());

        $this->get('/books?format=exe')->assertOk()->assertSee('Unknown format filter');
        $this->get('/books?format=apk')->assertOk()->assertSee('Unknown format filter');
    }

    public function test_invalid_format_is_ignored_and_preserves_valid_filters(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');
        $bookId = $this->catalogBook([
            'title' => 'Visible Match',
            'slug' => 'visible-match',
            'language_id' => $azArab,
        ]);
        $this->catalogFile($bookId, 'pdf');

        $response = $this->get('/books?q=Visible&lang=az-Arab&format=exe');

        $response->assertOk();
        $response->assertSee('Unknown format filter. Showing all formats.');
        $response->assertSee('Visible Match');
        $response->assertSee('value="Visible"', false);
        $response->assertSee('value="az-Arab" selected', false);
        $response->assertSee('value="" selected', false);
        $response->assertDontSee('format=exe', false);
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_non_string_and_invalid_utf8_formats_are_handled(): void
    {
        $bookId = $this->catalogBook(['title' => 'Ordinary Book', 'slug' => 'ordinary-book']);
        $this->catalogFile($bookId, 'pdf');

        $this->get('/books?format[]=pdf')
            ->assertOk()
            ->assertSee('Format filter must be a single format.')
            ->assertSee('Ordinary Book');

        $this->get('/books?format=%FF')
            ->assertOk()
            ->assertSee('Format filter must be valid UTF-8 text.')
            ->assertSee('Ordinary Book');
    }

    public function test_blank_format_shows_all_formats(): void
    {
        $bookId = $this->catalogBook(['title' => 'All Formats Book', 'slug' => 'all-formats-book']);
        $this->catalogFile($bookId, 'pdf');

        foreach (['/books', '/books?format=', '/books?format=%20'] as $url) {
            $response = $this->get($url);

            $response->assertOk();
            $response->assertSee('All Formats Book');
            $response->assertSee('value="" selected', false);
            $this->assertSame(1, $response->viewData('books')->total());
        }
    }

    public function test_draft_books_are_excluded_from_format_filtering(): void
    {
        $visible = $this->catalogBook(['title' => 'Visible PDF', 'slug' => 'visible-pdf']);
        $this->catalogFile($visible, 'pdf');

        $hidden = $this->catalogBook([
            'title' => 'Hidden PDF',
            'slug' => 'hidden-pdf',
            'status' => 'draft',
        ]);
        $this->catalogFile($hidden, 'pdf');

        $response = $this->get('/books?format=pdf');

        $response->assertOk();
        $response->assertSee('Visible PDF');
        $response->assertDontSee('Hidden PDF');
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_pagination_retains_search_language_and_format(): void
    {
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');

        for ($i = 1; $i <= 25; $i++) {
            $bookId = $this->catalogBook([
                'title' => sprintf('Match %02d', $i),
                'slug' => 'match-'.$i,
                'language_id' => $azLatn,
            ]);
            $this->catalogFile($bookId, 'pdf');
        }

        $first = $this->get('/books?q=Match&lang=az-Latn&format=pdf');

        $first->assertOk();
        $first->assertSee('Match 01');
        $first->assertSee('Match 24');
        $first->assertDontSee('Match 25');
        $first->assertSee('q=Match', false);
        $first->assertSee('lang=az-Latn', false);
        $first->assertSee('format=pdf', false);

        $second = $this->get('/books?q=Match&lang=az-Latn&format=pdf&page=2');

        $second->assertOk();
        $second->assertSee('Match 25');
        $second->assertDontSee('Match 01');
        $second->assertSee('value="pdf" selected', false);
    }

    public function test_clear_search_preserves_language_and_format(): void
    {
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');
        $bookId = $this->catalogBook([
            'title' => 'Match Book',
            'slug' => 'match-book',
            'language_id' => $azLatn,
        ]);
        $this->catalogFile($bookId, 'pdf');

        $response = $this->get('/books?q=Match&lang=az-Latn&format=pdf');

        $response->assertOk();
        $response->assertSee('Clear search');
        $response->assertSee(e(route('books.index', ['lang' => 'az-Latn', 'format' => 'pdf'])), false);
    }

    public function test_format_filter_with_no_results_shows_a_clear_message(): void
    {
        $bookId = $this->catalogBook(['title' => 'PDF Only', 'slug' => 'pdf-only']);
        $this->catalogFile($bookId, 'pdf');

        $response = $this->get('/books?format=epub');

        $response->assertOk();
        $response->assertSee('No books matched the selected format (EPUB)');
        $response->assertDontSee('PDF Only');
        $this->assertSame(0, $response->viewData('books')->total());
    }

    public function test_format_filter_does_not_write_to_database_or_change_counters(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Format Read Only',
            'slug' => 'format-read-only',
            'view_count' => 5,
        ]);
        $fileId = $this->catalogFile($bookId, 'pdf');
        DB::table('book_files')->where('id', $fileId)->update(['download_count' => 3]);

        $this->get('/books?format=pdf')->assertOk();

        $this->assertSame(5, (int) DB::table('books')->find($bookId)->view_count);
        $this->assertSame(3, (int) DB::table('book_files')->find($fileId)->download_count);
    }
}
