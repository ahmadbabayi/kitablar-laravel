<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class HomepageNavigationTest extends TestCase
{
    use CreatesAdminFixtures;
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

    public function test_root_is_a_homepage_with_intro_search_and_catalogue_link(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Explore books in Azerbaijani Turkish and other languages');
        $response->assertSee('Search by title, author, or translator. Read online or download books in the formats available.');
        $response->assertSee('Kitablar');
        $response->assertSee('action="'.route('books.index').'"', false);
        $response->assertSee('name="q"', false);
        $response->assertSee('Browse all books');
        $response->assertSee(route('books.index'), false);
        $response->assertSee('Recent in the catalogue.');
    }

    public function test_login_link_is_shown_to_guests_and_hidden_after_login(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Log in')
            ->assertSee('href="'.route('login').'"', false);

        $this->actingAs($this->memberUser())
            ->get('/')
            ->assertOk()
            ->assertDontSee('Log in')
            ->assertDontSee('href="'.route('login').'"', false)
            ->assertDontSee('Register');
    }

    public function test_public_footer_links_site_information_and_the_opds_guide(): void
    {
        foreach (['/', '/books'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('About Kitablar')
                ->assertSee('Contact and support')
                ->assertSee('OPDS guide')
                ->assertSee('href="'.route('home').'"', false)
                ->assertSee('href="'.route('contact.show').'"', false)
                ->assertSee('href="'.route('opds.guide').'"', false);
        }
    }

    public function test_homepage_browse_by_language_links_use_the_existing_language_filter(): void
    {
        $this->catalogLanguage('en', 'English', 'ltr');
        $this->catalogLanguage('fa', 'Persian', 'rtl');

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Browse by language');
        $response->assertSee('English');
        $response->assertSee('Persian');
        $response->assertSee(route('books.index', ['lang' => 'en']), false);
        $response->assertSee(route('books.index', ['lang' => 'fa']), false);
    }

    public function test_homepage_omits_browse_by_language_when_no_languages_exist(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('Browse by language');
    }

    public function test_books_path_is_the_complete_catalogue(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->catalogBook([
                'title' => sprintf('Catalogue %02d', $i),
                'slug' => 'catalogue-'.$i,
            ]);
        }

        $first = $this->get('/books');

        $first->assertOk();
        $first->assertSee('Catalogue 01');
        $first->assertSee('Catalogue 24');
        $first->assertDontSee('Catalogue 25');

        $second = $this->get('/books?page=2');

        $second->assertOk();
        $second->assertSee('Catalogue 25');
        $second->assertDontSee('Catalogue 01');
    }

    public function test_legacy_root_catalogue_urls_redirect_to_books_with_parameters(): void
    {
        $this->get('/?q=hello')->assertRedirect('/books?q=hello');
        $this->get('/?lang=fa')->assertRedirect('/books?lang=fa');
        $this->get('/?format=pdf')->assertRedirect('/books?format=pdf');
        $this->get('/?page=2')->assertRedirect('/books?page=2');

        $combined = $this->get('/?q=hello&lang=fa&format=pdf&page=3');

        $combined->assertRedirect('/books?q=hello&lang=fa&format=pdf&page=3');
    }

    public function test_legacy_redirect_preserves_empty_supported_parameters(): void
    {
        $this->get('/?q=')->assertRedirect('/books?q=');
        $this->get('/?lang=')->assertRedirect('/books?lang=');
    }

    public function test_unknown_root_parameters_do_not_trigger_a_redirect(): void
    {
        $this->get('/?utm_source=test')->assertOk();
    }

    public function test_book_pages_and_media_routes_remain_stable(): void
    {
        $bookId = $this->catalogBook(['title' => 'Stable Book', 'slug' => 'stable-book']);
        $this->catalogCover($bookId);
        $this->storeAsset('books/legacy/'.$bookId.'/cover.png', $this->pngBytes());
        $this->storeAsset('books/legacy/'.$bookId.'/coverthumb.png', $this->pngBytes());
        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/stable.pdf');
        $this->storeAsset('books/legacy/'.$bookId.'/files/stable.pdf', 'pdf-bytes');

        $this->get('/books/stable-book')->assertOk();
        $this->get('/books/stable-book/cover')->assertOk();
        $this->get('/books/stable-book/cover/thumbnail')->assertOk();
        $this->get('/books/stable-book/files/'.$fileId)->assertOk();
    }

    public function test_recent_section_uses_deterministic_update_order_and_published_only(): void
    {
        $old = $this->catalogBook(['title' => 'Oldest Update', 'slug' => 'oldest-update']);
        $new = $this->catalogBook(['title' => 'Newest Update', 'slug' => 'newest-update']);
        $draft = $this->catalogBook([
            'title' => 'Draft Update',
            'slug' => 'draft-update',
            'status' => 'draft',
        ]);

        DB::table('books')->where('id', $old)->update(['updated_at' => '2026-01-01 00:00:00']);
        DB::table('books')->where('id', $new)->update(['updated_at' => '2026-02-01 00:00:00']);
        DB::table('books')->where('id', $draft)->update(['updated_at' => '2026-03-01 00:00:00']);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Recent in the catalogue.');
        $response->assertSee('This is not a publication date.');
        $response->assertSee('Newest Update');
        $response->assertSee('Oldest Update');
        $response->assertDontSee('Draft Update');

        $recent = $response->viewData('recent');
        $this->assertSame(['Newest Update', 'Oldest Update'], $recent->pluck('title')->all());
    }

    public function test_recent_order_is_stable_for_equal_timestamps(): void
    {
        $first = $this->catalogBook(['title' => 'First Equal', 'slug' => 'first-equal']);
        $second = $this->catalogBook(['title' => 'Second Equal', 'slug' => 'second-equal']);

        DB::table('books')->whereIn('id', [$first, $second])->update(['updated_at' => '2026-01-01 00:00:00']);

        $response = $this->get('/');

        $this->assertSame(
            ['Second Equal', 'First Equal'],
            $response->viewData('recent')->pluck('title')->all()
        );
    }

    public function test_featured_section_uses_explicit_published_selections_and_is_omitted_when_empty(): void
    {
        $empty = $this->get('/');
        $empty->assertOk();
        $empty->assertDontSee('Featured books');

        $featured = $this->catalogBook([
            'title' => 'Editor Choice',
            'slug' => 'editor-choice',
            'featured' => 1,
        ]);
        $draftFeatured = $this->catalogBook([
            'title' => 'Draft Choice',
            'slug' => 'draft-choice',
            'featured' => 1,
            'status' => 'draft',
        ]);
        $notFeatured = $this->catalogBook([
            'title' => 'Ordinary Book',
            'slug' => 'ordinary-book',
        ]);

        DB::table('books')->where('id', $featured)->update(['updated_at' => '2026-01-01 00:00:00']);
        DB::table('books')->where('id', $draftFeatured)->update(['updated_at' => '2026-02-01 00:00:00']);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Featured books');
        $response->assertSee('Editor Choice');
        $response->assertDontSee('Draft Choice');
        $this->assertSame(['Editor Choice'], $response->viewData('featured')->pluck('title')->all());
        $this->assertNotContains('Ordinary Book', $response->viewData('featured')->pluck('title')->all());
    }

    public function test_deleted_books_are_excluded_from_homepage_sections(): void
    {
        $recent = $this->catalogBook(['title' => 'Deleted Recent', 'slug' => 'deleted-recent']);
        $featured = $this->catalogBook([
            'title' => 'Deleted Featured',
            'slug' => 'deleted-featured',
            'featured' => 1,
        ]);

        DB::table('books')->whereIn('id', [$recent, $featured])->update(['deleted_at' => now()]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('Deleted Recent');
        $response->assertDontSee('Deleted Featured');
        $response->assertDontSee('Featured books');
        $this->assertCount(0, $response->viewData('recent'));
        $this->assertCount(0, $response->viewData('featured'));
    }

    public function test_homepage_requests_do_not_write_to_the_database(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Home Read Only',
            'slug' => 'home-read-only',
            'view_count' => 8,
            'featured' => 1,
        ]);
        $fileId = $this->catalogFile($bookId, 'pdf');
        DB::table('book_files')->where('id', $fileId)->update(['download_count' => 2]);

        $this->get('/')->assertOk();
        $this->get('/books')->assertOk();

        $this->assertSame(8, (int) DB::table('books')->find($bookId)->view_count);
        $this->assertSame(2, (int) DB::table('book_files')->find($fileId)->download_count);
    }
}
