<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CatalogueLanguageFilterTest extends TestCase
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

    public function test_language_selector_is_accessible_and_uses_stored_codes(): void
    {
        $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');
        $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');
        $this->catalogLanguage('fa', 'Persian', 'rtl');

        $response = $this->get('/books');

        $response->assertOk();
        $response->assertSee('for="catalogue-language"', false);
        $response->assertSee('id="catalogue-language"', false);
        $response->assertSee('name="lang"', false);
        $response->assertSee('All languages');
        $response->assertSee('value="" selected', false);
        $response->assertSee('value="az-Arab"', false);
        $response->assertSee('value="az-Latn"', false);
        $response->assertSee('Azerbaijani (Arabic script)');
        $response->assertSee('Azerbaijani (Latin script)');
        $response->assertSee('action="'.route('books.index').'"', false);
        $response->assertDontSee('name="page"', false);

        $selected = $this->get('/books?lang=az-Latn');

        $selected->assertOk();
        $selected->assertSee('value="az-Latn" selected', false);
    }

    public function test_az_arabic_and_az_latin_are_distinct_language_filters(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');

        $this->catalogBook([
            'title' => 'Arabic Script Book',
            'slug' => 'arabic-script-book',
            'language_id' => $azArab,
        ]);

        $this->catalogBook([
            'title' => 'Latin Script Book',
            'slug' => 'latin-script-book',
            'language_id' => $azLatn,
        ]);

        $this->catalogBook([
            'title' => 'No Language Book',
            'slug' => 'no-language-book',
        ]);

        $arabic = $this->get('/books?lang=az-Arab');

        $arabic->assertOk();
        $arabic->assertSee('Arabic Script Book');
        $arabic->assertDontSee('Latin Script Book');
        $arabic->assertDontSee('No Language Book');
        $this->assertSame(1, $arabic->viewData('books')->total());

        $latin = $this->get('/books?lang=az-Latn');

        $latin->assertOk();
        $latin->assertSee('Latin Script Book');
        $latin->assertDontSee('Arabic Script Book');
        $latin->assertDontSee('No Language Book');
        $this->assertSame(1, $latin->viewData('books')->total());
    }

    public function test_all_languages_includes_books_with_null_language(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        $this->catalogBook([
            'title' => 'Arabic Language Book',
            'slug' => 'arabic-language-book',
            'language_id' => $azArab,
        ]);

        $this->catalogBook([
            'title' => 'Null Language Book',
            'slug' => 'null-language-book',
        ]);

        foreach (['/books', '/books?lang=', '/books?lang=%20'] as $url) {
            $response = $this->get($url);

            $response->assertOk();
            $response->assertSee('Arabic Language Book');
            $response->assertSee('Null Language Book');
            $this->assertSame(2, $response->viewData('books')->total());
        }
    }

    public function test_search_and_language_filter_are_combined_with_and(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');
        $this->catalogLanguage('fa', 'Persian', 'rtl');

        $this->catalogBook([
            'title' => 'Shared Match',
            'slug' => 'shared-arabic',
            'language_id' => $azArab,
        ]);

        $this->catalogBook([
            'title' => 'Shared Match',
            'slug' => 'shared-latin',
            'language_id' => $azLatn,
        ]);

        $this->catalogBook([
            'title' => 'Other Book',
            'slug' => 'other-arabic',
            'language_id' => $azArab,
        ]);

        $response = $this->get('/books?q=Shared&lang=az-Arab');

        $response->assertOk();
        $response->assertSee('Shared Match');
        $response->assertDontSee('Other Book');
        $this->assertSame(1, $response->viewData('books')->total());

        $other = $this->get('/books?q=Other&lang=az-Arab');

        $other->assertOk();
        $other->assertSee('Other Book');
        $other->assertDontSee('Shared Match');

        $empty = $this->get('/books?q=Shared&lang=fa');

        $empty->assertOk();
        $empty->assertSee('No books matched');
        $this->assertSame(0, $empty->viewData('books')->total());
    }

    public function test_draft_books_are_excluded_with_language_filter(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        $this->catalogBook([
            'title' => 'Visible Language Match',
            'slug' => 'visible-language-match',
            'language_id' => $azArab,
        ]);

        $this->catalogBook([
            'title' => 'Hidden Language Match',
            'slug' => 'hidden-language-match',
            'language_id' => $azArab,
            'status' => 'draft',
        ]);

        $response = $this->get('/books?lang=az-Arab');

        $response->assertOk();
        $response->assertSee('Visible Language Match');
        $response->assertDontSee('Hidden Language Match');
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_unknown_language_filter_is_ignored_and_not_propagated_in_pagination(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        for ($i = 1; $i <= 25; $i++) {
            $this->catalogBook([
                'title' => sprintf('Match %02d', $i),
                'slug' => 'match-'.$i,
                'language_id' => $azArab,
            ]);
        }

        $response = $this->get('/books?q=Match&lang=unknown');

        $response->assertOk();
        $response->assertSee('Unknown language filter. Showing all languages.');
        $response->assertSee('Match 01');
        $response->assertSee('Match 24');
        $response->assertDontSee('Match 25');
        $response->assertSee('q=Match', false);
        $response->assertDontSee('lang=unknown', false);
        $this->assertSame(25, $response->viewData('books')->total());
    }

    public function test_non_string_and_invalid_utf8_language_filters_are_handled(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        $this->catalogBook([
            'title' => 'Visible Search Book',
            'slug' => 'visible-search-book',
            'language_id' => $azArab,
        ]);

        $array = $this->get('/books?q=Visible&lang[]=az-Arab');

        $array->assertOk();
        $array->assertSee('Language filter must be a single language code.');
        $array->assertSee('Visible Search Book');

        $invalidUtf8 = $this->get('/books?q=Visible&lang=%FF');

        $invalidUtf8->assertOk();
        $invalidUtf8->assertSee('Language filter must be valid UTF-8 text.');
        $invalidUtf8->assertSee('Visible Search Book');
    }

    public function test_language_filter_with_no_results_shows_a_clear_message(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');
        $this->catalogLanguage('fa', 'Persian', 'rtl');

        $this->catalogBook([
            'title' => 'Arabic Book',
            'slug' => 'arabic-book',
            'language_id' => $azArab,
        ]);

        $response = $this->get('/books?lang=fa');

        $response->assertOk();
        $response->assertSee('No books matched the selected language (Persian)');
        $response->assertDontSee('Arabic Book');
        $this->assertSame(0, $response->viewData('books')->total());
    }

    public function test_pagination_retains_search_and_language(): void
    {
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');

        for ($i = 1; $i <= 25; $i++) {
            $this->catalogBook([
                'title' => sprintf('Match %02d', $i),
                'slug' => 'match-'.$i,
                'language_id' => $azLatn,
            ]);
        }

        $first = $this->get('/books?q=Match&lang=az-Latn');

        $first->assertOk();
        $first->assertSee('Match 01');
        $first->assertSee('Match 24');
        $first->assertDontSee('Match 25');
        $first->assertSee('q=Match', false);
        $first->assertSee('lang=az-Latn', false);
        $first->assertSee('value="az-Latn" selected', false);

        $second = $this->get('/books?q=Match&lang=az-Latn&page=2');

        $second->assertOk();
        $second->assertSee('Match 25');
        $second->assertDontSee('Match 01');
    }

    public function test_clear_search_preserves_the_selected_language(): void
    {
        $azLatn = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');

        $this->catalogBook([
            'title' => 'Match Book',
            'slug' => 'match-book',
            'language_id' => $azLatn,
        ]);

        $response = $this->get('/books?q=Match&lang=az-Latn');

        $response->assertOk();
        $response->assertSee('Clear search');
        $response->assertSee(route('books.index', ['lang' => 'az-Latn']), false);
    }

    public function test_all_languages_submission_preserves_search_text(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        $this->catalogBook([
            'title' => 'Preserved Search Book',
            'slug' => 'preserved-search-book',
            'language_id' => $azArab,
        ]);

        $response = $this->get('/books?q=Preserved&lang=');

        $response->assertOk();
        $response->assertSee('value="Preserved"', false);
        $response->assertSee('Preserved Search Book');
        $response->assertSee('value="" selected', false);
    }

    public function test_language_filter_does_not_write_to_database_or_change_counters(): void
    {
        $azArab = $this->catalogLanguage('az-Arab', 'Azerbaijani (Arabic script)', 'rtl');

        $bookId = $this->catalogBook([
            'title' => 'Filter Read Only',
            'slug' => 'filter-read-only',
            'language_id' => $azArab,
            'view_count' => 6,
        ]);

        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/filter.pdf');
        DB::table('book_files')->where('id', $fileId)->update(['download_count' => 2]);

        $this->get('/books?lang=az-Arab')->assertOk();
        $this->get('/books?q=Filter&lang=az-Arab')->assertOk();

        $this->assertSame(6, (int) DB::table('books')->find($bookId)->view_count);
        $this->assertSame(2, (int) DB::table('book_files')->find($fileId)->download_count);
    }
}
