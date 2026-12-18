<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class OpdsGuideTest extends TestCase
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

    public function test_guide_page_explains_opds_and_shows_the_named_route_feed_url(): void
    {
        $response = $this->get('/opds-guide');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');

        $response->assertSee('OPDS guide');
        $response->assertSee('Open Publication Distribution System');
        $response->assertSee('Add the catalogue to a reading app');
        $response->assertSee('Open your reading app');
        $response->assertSee('Paste the feed URL below');

        // The displayed URL is the full feed address generated from the named route.
        $response->assertSee(route('opds.index'), false);
        $response->assertSee('id="opds-feed-url"', false);

        // A direct link to the feed is labelled as a feed, not as the guide.
        $response->assertSee('OPDS feed (XML)');
    }

    public function test_guide_is_html_not_the_machine_readable_feed(): void
    {
        $guide = $this->get('/opds-guide');

        $guide->assertOk();
        $this->assertStringNotContainsString(
            'application/atom+xml',
            (string) $guide->headers->get('Content-Type')
        );

        // The feed route itself keeps its OPDS content type and XML body.
        // The root is now an OPDS 1.2 navigation feed.
        $feed = $this->get('/opds');

        $feed->assertOk();
        $feed->assertHeader('Content-Type', 'application/atom+xml;profile=opds-catalog;kind=navigation; charset=UTF-8');
        $this->assertStringStartsWith('<?xml', $feed->getContent());
    }

    public function test_reader_page_omits_the_public_footer(): void
    {
        $bookId = $this->catalogBook(['title' => 'Footer Reader', 'slug' => 'footer-reader']);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());

        $this->get('/books/footer-reader/read/'.$fileId)
            ->assertOk()
            ->assertDontSee('OPDS guide')
            ->assertDontSee('href="'.route('opds.guide').'"', false);
    }
}
