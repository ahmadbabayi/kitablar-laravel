<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class OpdsFeedTest extends TestCase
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

    public function test_feed_has_valid_opds_atom_structure_and_acquisition_links(): void
    {
        $bookId = $this->catalogBook([
            'title' => 'Tom & Jerry <script>',
            'slug' => 'tom-jerry',
            'description' => '<b>Description</b> & more',
        ]);
        $this->attachAuthor($bookId, $this->catalogPerson('Author & Co'));
        $pdfId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/book.pdf');

        $response = $this->get('/opds');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/atom+xml;profile=opds-catalog;kind=acquisition; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        $xml->registerXPathNamespace('opds', 'http://opds-spec.org/2010/catalog');
        $xml->registerXPathNamespace('dc', 'http://purl.org/dc/terms/');
        $xml->registerXPathNamespace('os', 'http://a9.com/-/spec/opensearch/1.1/');

        $this->assertSame('Kitablar catalogue', (string) $xml->title);
        $this->assertSame(url('/opds'), (string) $xml->id);
        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('Tom & Jerry <script>', (string) $xml->xpath('/a:feed/a:entry/a:title')[0]);
        $this->assertSame('Author & Co', (string) $xml->xpath('/a:feed/a:entry/a:author/a:name')[0]);
        $this->assertSame('<b>Description</b> & more', (string) $xml->xpath('/a:feed/a:entry/a:summary')[0]);
        $this->assertSame('1', (string) $xml->xpath('/a:feed/os:totalResults')[0]);

        $acquisition = $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/acquisition"]');
        $this->assertCount(1, $acquisition);
        $this->assertSame('application/pdf', (string) $acquisition[0]['type']);
        $this->assertSame(route('books.files.download', ['tom-jerry', $pdfId]), (string) $acquisition[0]['href']);

        $alternate = $xml->xpath('/a:feed/a:entry/a:link[@rel="alternate"]');
        $this->assertCount(1, $alternate);
        $this->assertSame(route('books.show', 'tom-jerry'), (string) $alternate[0]['href']);

        $this->assertStringContainsString('Tom &amp; Jerry &lt;script&gt;', $response->getContent());
        $this->assertStringNotContainsString('<script>', $response->getContent());
        $this->assertStringNotContainsString('/storage/', $response->getContent());
        $this->assertStringNotContainsString('books/legacy', $response->getContent());
    }

    public function test_feed_paginates_with_absolute_links(): void
    {
        for ($i = 1; $i <= 51; $i++) {
            $bookId = $this->catalogBook([
                'title' => sprintf('Feed %02d', $i),
                'slug' => 'feed-'.$i,
            ]);
            $this->catalogFile($bookId, 'epub');
        }

        $first = $this->get('/opds');
        $first->assertOk();

        $xml = simplexml_load_string($first->getContent());
        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');

        $this->assertCount(50, $xml->xpath('/a:feed/a:entry'));

        $next = $xml->xpath('/a:feed/a:link[@rel="next"]');
        $this->assertCount(1, $next);
        $this->assertSame(url('/opds?page=2'), (string) $next[0]['href']);

        $firstLink = $xml->xpath('/a:feed/a:link[@rel="first"]');
        $this->assertSame(url('/opds?page=1'), (string) $firstLink[0]['href']);

        $lastLink = $xml->xpath('/a:feed/a:link[@rel="last"]');
        $this->assertSame(url('/opds?page=2'), (string) $lastLink[0]['href']);

        $second = $this->get('/opds?page=2');
        $second->assertOk();

        $xml = simplexml_load_string($second->getContent());
        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));

        $previous = $xml->xpath('/a:feed/a:link[@rel="previous"]');
        $this->assertCount(1, $previous);
        $this->assertSame(url('/opds?page=1'), (string) $previous[0]['href']);
    }

    public function test_feed_excludes_unpublished_deleted_and_ineligible_books(): void
    {
        $published = $this->catalogBook(['title' => 'Published Feed', 'slug' => 'published-feed']);
        $this->catalogFile($published, 'pdf');

        $draft = $this->catalogBook([
            'title' => 'Draft Feed',
            'slug' => 'draft-feed',
            'status' => 'draft',
        ]);
        $this->catalogFile($draft, 'pdf');

        $deleted = $this->catalogBook(['title' => 'Deleted Feed', 'slug' => 'deleted-feed']);
        $this->catalogFile($deleted, 'pdf');
        DB::table('books')->where('id', $deleted)->update(['deleted_at' => now()]);

        $blocked = $this->catalogBook(['title' => 'Blocked Feed', 'slug' => 'blocked-feed']);
        $this->catalogFile($blocked, 'exe');
        $this->catalogFile($blocked, 'apk');

        $this->catalogBook(['title' => 'No Files Feed', 'slug' => 'no-files-feed']);

        $response = $this->get('/opds');

        $response->assertOk();
        $response->assertSee('Published Feed');
        $response->assertDontSee('Draft Feed');
        $response->assertDontSee('Deleted Feed');
        $response->assertDontSee('Blocked Feed');
        $response->assertDontSee('No Files Feed');

        $xml = simplexml_load_string($response->getContent());
        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
    }

    public function test_feed_only_advertises_allowed_acquisition_formats(): void
    {
        $bookId = $this->catalogBook(['title' => 'Mixed Formats', 'slug' => 'mixed-formats']);
        $pdf = $this->catalogFile($bookId, 'pdf');
        $epub = $this->catalogFile($bookId, 'epub');
        $exe = $this->catalogFile($bookId, 'exe');
        $apk = $this->catalogFile($bookId, 'apk');

        $response = $this->get('/opds');

        $response->assertOk();
        $response->assertSee(route('books.files.download', ['mixed-formats', $pdf]), false);
        $response->assertSee(route('books.files.download', ['mixed-formats', $epub]), false);
        $response->assertDontSee(route('books.files.download', ['mixed-formats', $exe]), false);
        $response->assertDontSee(route('books.files.download', ['mixed-formats', $apk]), false);
    }
}
