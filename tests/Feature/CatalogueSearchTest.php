<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CatalogueSearchTest extends TestCase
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

    public function test_search_form_is_accessible_and_keeps_the_query_visible(): void
    {
        $this->catalogBook([
            'title' => 'Searchable Book',
            'slug' => 'searchable-book',
        ]);

        $response = $this->get('/books?q='.urlencode('Searchable Book'));

        $response->assertOk();
        $response->assertSee('for="catalogue-search"', false);
        $response->assertSee('Search the catalogue');
        $response->assertSee('name="q"', false);
        $response->assertSee('value="Searchable Book"', false);
        $response->assertSee('dir="auto"', false);
        $response->assertSee('result', false);
    }

    public function test_title_author_and_translator_matches_are_found(): void
    {
        $this->catalogBook([
            'title' => 'Alpha Title',
            'slug' => 'alpha-title',
        ]);

        $authorBook = $this->catalogBook([
            'title' => 'Beta Book',
            'slug' => 'beta-book',
        ]);
        $this->attachAuthor($authorBook, $this->catalogPerson('Author Beta'));

        $translatorBook = $this->catalogBook([
            'title' => 'Gamma Book',
            'slug' => 'gamma-book',
        ]);
        $this->attachTranslator($translatorBook, $this->catalogPerson('Translator Gamma'));

        $this->catalogBook([
            'title' => 'Delta Book',
            'slug' => 'delta-book',
        ]);

        $this->get('/books?q=Alpha')
            ->assertOk()
            ->assertSee('Alpha Title')
            ->assertDontSee('Beta Book');

        $this->get('/books?q=Beta')
            ->assertOk()
            ->assertSee('Beta Book')
            ->assertDontSee('Alpha Title');

        $this->get('/books?q=Gamma')
            ->assertOk()
            ->assertSee('Gamma Book')
            ->assertDontSee('Alpha Title');
    }

    public function test_persian_and_both_azerbaijani_scripts_match_exactly(): void
    {
        $this->catalogBook([
            'title' => 'کاروان حجاز',
            'slug' => 'persian-book',
        ]);

        $this->catalogBook([
            'title' => 'آذربایجان دیلی',
            'slug' => 'az-arabic-book',
        ]);

        $this->catalogBook([
            'title' => 'Azərbaycan dili',
            'slug' => 'az-latin-book',
        ]);

        $this->get('/books?q='.urlencode('کاروان'))
            ->assertOk()
            ->assertSee('کاروان حجاز');

        $this->get('/books?q='.urlencode('آذربایجان'))
            ->assertOk()
            ->assertSee('آذربایجان دیلی');

        $this->get('/books?q='.urlencode('Azərbaycan'))
            ->assertOk()
            ->assertSee('Azərbaycan dili');
    }

    public function test_non_ascii_case_and_arabic_persian_variants_are_not_normalized(): void
    {
        $this->catalogBook([
            'title' => 'Əlifba',
            'slug' => 'az-case-book',
        ]);

        $this->catalogBook([
            'title' => 'کتاب فارسی',
            'slug' => 'persian-kaf-book',
        ]);

        $this->catalogBook([
            'title' => 'آذربایجان',
            'slug' => 'madda-book',
        ]);

        $this->get('/books?q='.urlencode('əlifba'))
            ->assertOk()
            ->assertDontSee('Əlifba');

        $this->get('/books?q='.urlencode('كتاب'))
            ->assertOk()
            ->assertDontSee('کتاب فارسی');

        $this->get('/books?q='.urlencode('اذربایجان'))
            ->assertOk()
            ->assertDontSee('آذربایجان');
    }

    public function test_blank_query_shows_the_ordinary_catalogue(): void
    {
        $this->catalogBook([
            'title' => 'Ordinary Book',
            'slug' => 'ordinary-book',
        ]);

        $response = $this->get('/books?q=%20%20%20');

        $response->assertOk();
        $response->assertSee('Ordinary Book');
        $response->assertDontSee('No books matched');
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_invalid_query_input_is_handled_without_a_server_error(): void
    {
        $this->catalogBook([
            'title' => 'Ordinary Book',
            'slug' => 'ordinary-book',
        ]);

        $this->get('/books?q[]=x')
            ->assertOk()
            ->assertSee('Search query must be plain text.')
            ->assertSee('Ordinary Book');

        $this->get('/books?q='.str_repeat('a', 101))
            ->assertOk()
            ->assertSee('Search query must be 100 characters or fewer.')
            ->assertSee('Ordinary Book');

        $this->get('/books?q=%FF')
            ->assertOk()
            ->assertSee('Search query must be valid UTF-8 text.')
            ->assertSee('Ordinary Book');
    }

    public function test_percent_underscore_and_escape_characters_are_literal(): void
    {
        $this->catalogBook([
            'title' => '100% Pure',
            'slug' => 'percent-book',
        ]);

        $this->catalogBook([
            'title' => '100X Pure',
            'slug' => 'percent-other',
        ]);

        $this->catalogBook([
            'title' => 'under_score',
            'slug' => 'underscore-book',
        ]);

        $this->catalogBook([
            'title' => 'underXscore',
            'slug' => 'underscore-other',
        ]);

        $this->catalogBook([
            'title' => 'Wow!',
            'slug' => 'bang-book',
        ]);

        $this->catalogBook([
            'title' => 'WowX',
            'slug' => 'bang-other',
        ]);

        $this->get('/books?q='.urlencode('%'))
            ->assertOk()
            ->assertSee('100% Pure')
            ->assertDontSee('100X Pure')
            ->assertDontSee('under_score');

        $this->get('/books?q='.urlencode('_'))
            ->assertOk()
            ->assertSee('under_score')
            ->assertDontSee('underXscore')
            ->assertDontSee('100% Pure');

        $this->get('/books?q='.urlencode('100%'))
            ->assertOk()
            ->assertSee('100% Pure')
            ->assertDontSee('100X Pure');

        $this->get('/books?q='.urlencode('under_'))
            ->assertOk()
            ->assertSee('under_score')
            ->assertDontSee('underXscore');

        $bang = $this->get('/books?q='.urlencode('Wow!'));

        $bang->assertOk();
        $bang->assertSee('Wow!');
        $bang->assertDontSee('WowX');
        $this->assertSame(1, $bang->viewData('books')->total());
    }

    public function test_no_results_shows_a_clear_message(): void
    {
        $this->catalogBook([
            'title' => 'Existing Book',
            'slug' => 'existing-book',
        ]);

        $response = $this->get('/books?q='.urlencode('NoSuchBook'));

        $response->assertOk();
        $response->assertSee('No books matched');
        $response->assertSee('NoSuchBook');
        $response->assertDontSee('Existing Book');
    }

    public function test_a_book_matching_multiple_fields_appears_only_once(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Duplicate Match',
            'slug' => 'duplicate-match',
        ]);

        $person = $this->catalogPerson('Duplicate Match');
        $this->attachAuthor($bookId, $person);
        $this->attachTranslator($bookId, $person);

        $response = $this->get('/books?q='.urlencode('Duplicate'));

        $response->assertOk();
        $this->assertSame(1, $response->viewData('books')->total());
        $this->assertSame(1, $response->viewData('books')->getCollection()->count());
    }

    public function test_draft_books_are_excluded_from_search(): void
    {
        $this->catalogBook([
            'title' => 'Visible Match',
            'slug' => 'visible-match',
        ]);

        $this->catalogBook([
            'title' => 'Hidden Match',
            'slug' => 'hidden-match',
            'status' => 'draft',
        ]);

        $response = $this->get('/books?q='.urlencode('Match'));

        $response->assertOk();
        $response->assertSee('Visible Match');
        $response->assertDontSee('Hidden Match');
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_pagination_retains_the_query_and_stable_ordering(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->catalogBook([
                'title' => sprintf('Match %02d', $i),
                'slug' => 'match-'.$i,
            ]);
        }

        $first = $this->get('/books?q='.urlencode('Match'));

        $first->assertOk();
        $first->assertSee('Match 01');
        $first->assertSee('Match 24');
        $first->assertDontSee('Match 25');
        $first->assertSee('q=Match', false);

        $second = $this->get('/books?q=Match&page=2');

        $second->assertOk();
        $second->assertSee('Match 25');
        $second->assertDontSee('Match 01');
    }

    public function test_search_does_not_write_to_the_database_or_change_counters(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Search Read Only',
            'slug' => 'search-read-only',
            'view_count' => 9,
        ]);

        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/search.pdf');
        DB::table('book_files')->where('id', $fileId)->update(['download_count' => 4]);

        $this->attachAuthor($bookId, $this->catalogPerson('Search Author'));

        $this->get('/books?q=Search')->assertOk();
        $this->get('/books?q='.urlencode('Search Author'))->assertOk();

        $this->assertSame(9, (int) DB::table('books')->find($bookId)->view_count);
        $this->assertSame(4, (int) DB::table('book_files')->find($fileId)->download_count);
    }
}
