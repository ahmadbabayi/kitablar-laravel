<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class OpdsFeedTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private const ACQUISITION_TYPE = 'application/atom+xml;profile=opds-catalog;kind=acquisition';

    private const NAVIGATION_TYPE = 'application/atom+xml;profile=opds-catalog;kind=navigation';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_root_is_a_navigation_feed_with_direct_language_entries(): void
    {
        $english = $this->catalogLanguage('en', 'English');
        $persian = $this->catalogLanguage('fa', 'فارسی', 'rtl');
        $draftOnly = $this->catalogLanguage('de', 'Deutsch');

        $englishBook = $this->catalogBook(['title' => 'English Book', 'slug' => 'english-book', 'language_id' => $english]);
        $this->catalogFile($englishBook, 'epub');

        $persianBook = $this->catalogBook(['title' => 'کتاب فارسی', 'slug' => 'persian-book', 'language_id' => $persian]);
        $this->catalogFile($persianBook, 'pdf');

        $germanBook = $this->catalogBook(['title' => 'German Draft', 'slug' => 'german-draft', 'language_id' => $draftOnly, 'status' => 'draft']);
        $this->catalogFile($germanBook, 'pdf');

        $response = $this->get('/opds');

        $response->assertOk();
        $response->assertHeader('Content-Type', self::NAVIGATION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($response->getContent());

        $this->assertSame(url('/opds'), (string) $xml->id);
        $this->assertSame('Kitablar catalogue', (string) $xml->title);

        // The root never lists books or acquisition links.
        $this->assertCount(0, $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/acquisition"]'));
        $this->assertCount(0, $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/image"]'));

        // Order: All Books, the two eligible languages, then File Formats.
        $titles = array_map(
            fn (SimpleXMLElement $entry): string => (string) $entry->title,
            $xml->xpath('/a:feed/a:entry')
        );
        $this->assertSame(['All Books', 'English', 'فارسی', 'File Formats'], $titles);

        $allBooks = $this->linksByRel($this->entryForTitle($xml, 'All Books'));
        $this->assertSame(route('opds.books'), $allBooks['subsection']['href']);
        $this->assertSame(self::ACQUISITION_TYPE, $allBooks['subsection']['type']);

        $englishEntry = $this->linksByRel($this->entryForTitle($xml, 'English'));
        $this->assertSame(route('opds.language', 'en'), $englishEntry['subsection']['href']);
        $this->assertSame(self::ACQUISITION_TYPE, $englishEntry['subsection']['type']);

        $persianEntry = $this->linksByRel($this->entryForTitle($xml, 'فارسی'));
        $this->assertSame(route('opds.language', 'fa'), $persianEntry['subsection']['href']);

        $formatsEntry = $this->linksByRel($this->entryForTitle($xml, 'File Formats'));
        $this->assertSame(route('opds.formats'), $formatsEntry['subsection']['href']);
        $this->assertSame(self::NAVIGATION_TYPE, $formatsEntry['subsection']['type']);

        // OpenSearch advertisement and self link.
        $search = $xml->xpath('/a:feed/a:link[@rel="search"]');
        $this->assertCount(1, $search);
        $this->assertSame('application/opensearchdescription+xml', (string) $search[0]['type']);
        $this->assertSame(route('opds.opensearch'), (string) $search[0]['href']);

        $self = $xml->xpath('/a:feed/a:link[@rel="self"]');
        $this->assertCount(1, $self);
        $this->assertSame(url('/opds'), (string) $self[0]['href']);
        $this->assertSame(self::NAVIGATION_TYPE, (string) $self[0]['type']);

        // A language with no eligible public entry, and its hidden book, are absent.
        $this->assertStringNotContainsString('Deutsch', $response->getContent());
        $response->assertDontSee('German Draft');
        $response->assertDontSee('English Book');
    }

    public function test_language_feed_filters_by_language_and_paginates(): void
    {
        $azerbaijani = $this->catalogLanguage('az', 'Azərbaycan dili');
        $persian = $this->catalogLanguage('fa', 'فارسی');

        for ($i = 1; $i <= 51; $i++) {
            $bookId = $this->catalogBook([
                'title' => sprintf('Az %02d', $i),
                'slug' => 'az-'.$i,
                'language_id' => $azerbaijani,
            ]);
            $this->catalogFile($bookId, 'epub');
        }

        $persianBook = $this->catalogBook(['title' => 'کتاب فارسی', 'slug' => 'fa-only', 'language_id' => $persian]);
        $this->catalogFile($persianBook, 'pdf');

        $first = $this->get('/opds/languages/az');

        $first->assertOk();
        $first->assertHeader('Content-Type', self::ACQUISITION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($first->getContent());

        $this->assertSame(route('opds.language', 'az'), (string) $xml->id);
        $this->assertCount(50, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('51', (string) $xml->xpath('/a:feed/os:totalResults')[0]);
        $this->assertSame(url('/opds/languages/az?page=2'), (string) $xml->xpath('/a:feed/a:link[@rel="next"]')[0]['href']);
        $this->assertSame(url('/opds/languages/az?page=1'), (string) $xml->xpath('/a:feed/a:link[@rel="first"]')[0]['href']);
        $this->assertSame(url('/opds/languages/az?page=2'), (string) $xml->xpath('/a:feed/a:link[@rel="last"]')[0]['href']);

        $first->assertDontSee('کتاب فارسی');

        $second = $this->get('/opds/languages/az?page=2');

        $second->assertOk();

        $xml = $this->parse($second->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('Az 51', (string) $xml->xpath('/a:feed/a:entry/a:title')[0]);
        $this->assertSame(url('/opds/languages/az?page=1'), (string) $xml->xpath('/a:feed/a:link[@rel="previous"]')[0]['href']);

        $acquisition = $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/acquisition"]');
        $this->assertCount(1, $acquisition);
        $this->assertSame('application/epub+zip', (string) $acquisition[0]['type']);
        $this->assertStringContainsString('/books/az-51/files/', (string) $acquisition[0]['href']);
    }

    public function test_formats_navigation_lists_available_formats_and_feeds_filter_links(): void
    {
        $both = $this->catalogBook(['title' => 'Both Formats', 'slug' => 'both-formats']);
        $pdf = $this->catalogFile($both, 'pdf');
        $epub = $this->catalogFile($both, 'epub');

        $pdfOnly = $this->catalogBook(['title' => 'Only Pdf', 'slug' => 'only-pdf']);
        $this->catalogFile($pdfOnly, 'pdf');

        $blocked = $this->catalogBook(['title' => 'Blocked Format', 'slug' => 'blocked-format']);
        $this->catalogFile($blocked, 'exe');
        $this->catalogFile($blocked, 'apk');

        $navigation = $this->get('/opds/formats');

        $navigation->assertOk();
        $navigation->assertHeader('Content-Type', self::NAVIGATION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($navigation->getContent());

        $this->assertSame(route('opds.formats'), (string) $xml->id);

        $titles = array_map(
            fn (SimpleXMLElement $entry): string => (string) $entry->title,
            $xml->xpath('/a:feed/a:entry')
        );
        $this->assertSame(['PDF', 'EPUB'], $titles);

        $pdfEntry = $this->linksByRel($this->entryForTitle($xml, 'PDF'));
        $this->assertSame(route('opds.format', 'pdf'), $pdfEntry['subsection']['href']);
        $this->assertSame(self::ACQUISITION_TYPE, $pdfEntry['subsection']['type']);

        $epubEntry = $this->linksByRel($this->entryForTitle($xml, 'EPUB'));
        $this->assertSame(route('opds.format', 'epub'), $epubEntry['subsection']['href']);

        $navigation->assertDontSee('Blocked Format');
        $navigation->assertDontSee('EXE');
        $navigation->assertDontSee('APK');

        // The EPUB feed lists each matching book once and only advertises EPUB.
        $epubFeed = $this->get('/opds/formats/epub');

        $epubFeed->assertOk();
        $epubFeed->assertHeader('Content-Type', self::ACQUISITION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($epubFeed->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('Both Formats', (string) $xml->xpath('/a:feed/a:entry/a:title')[0]);

        $epubLinks = $this->linksByRel($xml->xpath('/a:feed/a:entry')[0]);
        $this->assertSame(route('books.files.download', ['both-formats', $epub]), $epubLinks['http://opds-spec.org/acquisition']['href']);
        $this->assertSame('application/epub+zip', $epubLinks['http://opds-spec.org/acquisition']['type']);
        $epubFeed->assertDontSee(route('books.files.download', ['both-formats', $pdf]), false);

        // The PDF feed lists every matching book and never advertises EPUB.
        $pdfFeed = $this->get('/opds/formats/pdf');

        $pdfFeed->assertOk();

        $xml = $this->parse($pdfFeed->getContent());

        $pdfTitles = array_map(
            fn (SimpleXMLElement $entry): string => (string) $entry->title,
            $xml->xpath('/a:feed/a:entry')
        );
        $this->assertSame(['Both Formats', 'Only Pdf'], $pdfTitles);

        $acquisition = $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/acquisition"]');
        $this->assertCount(2, $acquisition);

        foreach ($acquisition as $link) {
            $this->assertSame('application/pdf', (string) $link['type']);
        }

        $pdfFeed->assertDontSee(route('books.files.download', ['both-formats', $epub]), false);

        // A non-catalogued format is not routable.
        $this->get('/opds/formats/exe')->assertNotFound();
    }

    public function test_all_books_feed_paginates_with_absolute_links(): void
    {
        for ($i = 1; $i <= 51; $i++) {
            $bookId = $this->catalogBook(['title' => sprintf('Feed %02d', $i), 'slug' => 'feed-'.$i]);
            $this->catalogFile($bookId, 'epub');
        }

        $first = $this->get('/opds/books');

        $first->assertOk();
        $first->assertHeader('Content-Type', self::ACQUISITION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($first->getContent());

        $this->assertCount(50, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('51', (string) $xml->xpath('/a:feed/os:totalResults')[0]);
        $this->assertSame(url('/opds/books?page=2'), (string) $xml->xpath('/a:feed/a:link[@rel="next"]')[0]['href']);
        $this->assertSame(url('/opds/books?page=1'), (string) $xml->xpath('/a:feed/a:link[@rel="first"]')[0]['href']);
        $this->assertSame(url('/opds/books?page=2'), (string) $xml->xpath('/a:feed/a:link[@rel="last"]')[0]['href']);

        $second = $this->get('/opds/books?page=2');

        $second->assertOk();

        $xml = $this->parse($second->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame(url('/opds/books?page=1'), (string) $xml->xpath('/a:feed/a:link[@rel="previous"]')[0]['href']);
    }

    public function test_all_books_feed_excludes_unpublished_and_keeps_the_download_flow(): void
    {
        $published = $this->catalogBook(['title' => 'Published Feed', 'slug' => 'published-feed']);
        $pdf = $this->catalogFile($published, 'pdf', 'books/legacy/'.$published.'/files/book.pdf');
        $this->storeAsset('books/legacy/'.$published.'/files/book.pdf', '%PDF-1.4 synthetic');

        $draft = $this->catalogBook(['title' => 'Draft Feed', 'slug' => 'draft-feed', 'status' => 'draft']);
        $this->catalogFile($draft, 'pdf');

        $removed = $this->catalogBook(['title' => 'Removed Feed', 'slug' => 'removed-feed']);
        $this->catalogFile($removed, 'pdf');
        DB::table('books')->where('id', $removed)->update(['removed_at' => now()]);

        $deleted = $this->catalogBook(['title' => 'Deleted Feed', 'slug' => 'deleted-feed']);
        $this->catalogFile($deleted, 'pdf');
        DB::table('books')->where('id', $deleted)->update(['deleted_at' => now()]);

        $blocked = $this->catalogBook(['title' => 'Blocked Feed', 'slug' => 'blocked-feed']);
        $this->catalogFile($blocked, 'exe');
        $this->catalogFile($blocked, 'apk');

        $this->catalogBook(['title' => 'No Files Feed', 'slug' => 'no-files-feed']);

        $response = $this->get('/opds/books');

        $response->assertOk();

        $xml = $this->parse($response->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('Published Feed', (string) $xml->xpath('/a:feed/a:entry/a:title')[0]);

        $acquisition = $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/acquisition"]');
        $this->assertCount(1, $acquisition);
        $this->assertSame('application/pdf', (string) $acquisition[0]['type']);
        $this->assertSame(route('books.files.download', ['published-feed', $pdf]), (string) $acquisition[0]['href']);

        $response->assertDontSee('Draft Feed');
        $response->assertDontSee('Removed Feed');
        $response->assertDontSee('Deleted Feed');
        $response->assertDontSee('Blocked Feed');
        $response->assertDontSee('No Files Feed');

        // No private paths or direct storage URLs leak into the feed.
        $response->assertDontSee('/storage/', false);
        $response->assertDontSee('books/legacy', false);

        // The advertised acquisition link still resolves through the existing route.
        $download = $this->get(route('books.files.download', ['published-feed', $pdf]));
        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_acquisition_feeds_advertise_cover_and_thumbnail_with_actual_mime_types(): void
    {
        $png = $this->catalogBook(['title' => 'Png Book', 'slug' => 'png-book']);
        $this->catalogFile($png, 'epub');
        $this->catalogCover($png);
        $this->storeAsset('books/legacy/'.$png.'/cover.png', $this->pngBytes());
        $this->storeAsset('books/legacy/'.$png.'/coverthumb.png', $this->pngBytes());

        $jpeg = $this->catalogBook(['title' => 'Jpeg Book', 'slug' => 'jpeg-book']);
        $this->catalogFile($jpeg, 'epub');
        $this->catalogCover($jpeg, 'books/legacy/'.$jpeg.'/cover.jpg', 'books/legacy/'.$jpeg.'/coverthumb.jpg');
        $this->storeAsset('books/legacy/'.$jpeg.'/cover.jpg', $this->jpegBytes());
        $this->storeAsset('books/legacy/'.$jpeg.'/coverthumb.jpg', $this->jpegBytes());

        $gif = $this->catalogBook(['title' => 'Gif Book', 'slug' => 'gif-book']);
        $this->catalogFile($gif, 'epub');
        $this->catalogCover($gif, 'books/legacy/'.$gif.'/cover.gif', 'books/legacy/'.$gif.'/coverthumb.gif');
        $this->storeAsset('books/legacy/'.$gif.'/cover.gif', $this->gifBytes());
        $this->storeAsset('books/legacy/'.$gif.'/coverthumb.gif', $this->gifBytes());

        $response = $this->get('/opds/books');

        $response->assertOk();

        $xml = $this->parse($response->getContent());

        $pngLinks = $this->linksByRel($this->entryForTitle($xml, 'Png Book'));
        $this->assertSame('image/png', $pngLinks['http://opds-spec.org/image']['type']);
        $this->assertSame(route('books.cover', 'png-book'), $pngLinks['http://opds-spec.org/image']['href']);
        $this->assertSame('image/png', $pngLinks['http://opds-spec.org/image/thumbnail']['type']);
        $this->assertSame(route('books.cover.thumbnail', 'png-book'), $pngLinks['http://opds-spec.org/image/thumbnail']['href']);

        $jpegLinks = $this->linksByRel($this->entryForTitle($xml, 'Jpeg Book'));
        $this->assertSame('image/jpeg', $jpegLinks['http://opds-spec.org/image']['type']);
        $this->assertSame(route('books.cover', 'jpeg-book'), $jpegLinks['http://opds-spec.org/image']['href']);
        $this->assertSame('image/jpeg', $jpegLinks['http://opds-spec.org/image/thumbnail']['type']);
        $this->assertSame(route('books.cover.thumbnail', 'jpeg-book'), $jpegLinks['http://opds-spec.org/image/thumbnail']['href']);

        $gifLinks = $this->linksByRel($this->entryForTitle($xml, 'Gif Book'));
        $this->assertSame('image/gif', $gifLinks['http://opds-spec.org/image']['type']);
        $this->assertSame(route('books.cover', 'gif-book'), $gifLinks['http://opds-spec.org/image']['href']);
        $this->assertSame('image/gif', $gifLinks['http://opds-spec.org/image/thumbnail']['type']);

        // The advertised artwork URLs are public and fetchable without a session.
        $this->get(route('books.cover', 'png-book'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('books.cover.thumbnail', 'png-book'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('books.cover', 'jpeg-book'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('books.cover', 'gif-book'))->assertOk()->assertHeader('Content-Type', 'image/gif');

        $response->assertDontSee('/storage/', false);
        $response->assertDontSee('books/legacy', false);
    }

    public function test_artwork_links_are_omitted_for_missing_or_unsupported_images(): void
    {
        $noCover = $this->catalogBook(['title' => 'No Cover', 'slug' => 'no-cover']);
        $this->catalogFile($noCover, 'pdf');

        // A cover record whose underlying files were never copied.
        $missing = $this->catalogBook(['title' => 'Missing Cover', 'slug' => 'missing-cover']);
        $this->catalogFile($missing, 'pdf');
        $this->catalogCover($missing);

        // Only a supplementary gallery image exists; it must not be used.
        $gallery = $this->catalogBook(['title' => 'Gallery Only', 'slug' => 'gallery-only']);
        $this->catalogFile($gallery, 'pdf');
        DB::table('book_images')->insert([
            'book_id' => $gallery,
            'role' => 'gallery',
            'path' => 'books/legacy/'.$gallery.'/gallery.png',
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
        $this->storeAsset('books/legacy/'.$gallery.'/gallery.png', $this->pngBytes());

        // A cover resource that is not a JPEG, PNG or GIF image.
        $unsupported = $this->catalogBook(['title' => 'Unsupported Cover', 'slug' => 'unsupported-cover']);
        $this->catalogFile($unsupported, 'pdf');
        $this->catalogCover($unsupported, 'books/legacy/'.$unsupported.'/cover.webp', 'books/legacy/'.$unsupported.'/cover.webp');
        $this->storeAsset('books/legacy/'.$unsupported.'/cover.webp', 'this is not an image');

        $response = $this->get('/opds/books');

        $response->assertOk();

        $xml = $this->parse($response->getContent());

        $this->assertCount(0, $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/image"]'));
        $this->assertCount(0, $xml->xpath('/a:feed/a:entry/a:link[@rel="http://opds-spec.org/image/thumbnail"]'));

        $response->assertDontSee('gallery.png');
        $response->assertDontSee('/storage/', false);
        $response->assertDontSee('books/legacy', false);
    }

    public function test_cover_without_a_stored_thumbnail_emits_only_the_cover_relation(): void
    {
        // Cover plus a real reduced-size thumbnail: both relations are emitted.
        $withThumbnail = $this->catalogBook(['title' => 'With Thumbnail', 'slug' => 'with-thumbnail']);
        $this->catalogFile($withThumbnail, 'pdf');
        $this->catalogCover($withThumbnail);
        $this->storeAsset('books/legacy/'.$withThumbnail.'/cover.png', $this->pngBytes());
        $this->storeAsset('books/legacy/'.$withThumbnail.'/coverthumb.png', $this->pngBytes());

        // Cover with no stored thumbnail path: only the cover relation is emitted.
        $withoutThumbnail = $this->catalogBook(['title' => 'Without Thumbnail', 'slug' => 'without-thumbnail']);
        $this->catalogFile($withoutThumbnail, 'pdf');
        $this->catalogCover($withoutThumbnail);
        DB::table('book_images')
            ->where('book_id', $withoutThumbnail)
            ->where('role', 'cover')
            ->update(['thumbnail_path' => null]);
        $this->storeAsset('books/legacy/'.$withoutThumbnail.'/cover.png', $this->pngBytes());

        $response = $this->get('/opds/books');

        $response->assertOk();

        $xml = $this->parse($response->getContent());

        $withLinks = $this->linksByRel($this->entryForTitle($xml, 'With Thumbnail'));
        $this->assertSame(route('books.cover', 'with-thumbnail'), $withLinks['http://opds-spec.org/image']['href']);
        $this->assertSame(route('books.cover.thumbnail', 'with-thumbnail'), $withLinks['http://opds-spec.org/image/thumbnail']['href']);

        $withoutLinks = $this->linksByRel($this->entryForTitle($xml, 'Without Thumbnail'));
        $this->assertArrayHasKey('http://opds-spec.org/image', $withoutLinks);
        $this->assertArrayNotHasKey('http://opds-spec.org/image/thumbnail', $withoutLinks);
    }

    public function test_artwork_includes_only_the_relation_that_resolves(): void
    {
        // Full cover present, designated thumbnail missing.
        $imageOnly = $this->catalogBook(['title' => 'Image Only', 'slug' => 'image-only']);
        $this->catalogFile($imageOnly, 'pdf');
        $this->catalogCover($imageOnly, 'books/legacy/'.$imageOnly.'/cover.png', 'books/legacy/'.$imageOnly.'/coverthumb.png');
        $this->storeAsset('books/legacy/'.$imageOnly.'/cover.png', $this->pngBytes());

        // Full cover missing, designated thumbnail present.
        $thumbnailOnly = $this->catalogBook(['title' => 'Thumbnail Only', 'slug' => 'thumbnail-only']);
        $this->catalogFile($thumbnailOnly, 'pdf');
        $this->catalogCover($thumbnailOnly, 'books/legacy/'.$thumbnailOnly.'/cover.png', 'books/legacy/'.$thumbnailOnly.'/coverthumb.png');
        $this->storeAsset('books/legacy/'.$thumbnailOnly.'/coverthumb.png', $this->pngBytes());

        $response = $this->get('/opds/books');

        $response->assertOk();

        $xml = $this->parse($response->getContent());

        $imageLinks = $this->linksByRel($this->entryForTitle($xml, 'Image Only'));
        $this->assertArrayHasKey('http://opds-spec.org/image', $imageLinks);
        $this->assertArrayNotHasKey('http://opds-spec.org/image/thumbnail', $imageLinks);

        $thumbnailLinks = $this->linksByRel($this->entryForTitle($xml, 'Thumbnail Only'));
        $this->assertArrayHasKey('http://opds-spec.org/image/thumbnail', $thumbnailLinks);
        $this->assertArrayNotHasKey('http://opds-spec.org/image', $thumbnailLinks);
    }

    public function test_opensearch_descriptor_advertises_an_absolute_search_template(): void
    {
        $response = $this->get('/opds/opensearch');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/opensearchdescription+xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $xml->registerXPathNamespace('os', 'http://a9.com/-/spec/opensearch/1.1/');

        $urls = $xml->xpath('/os:OpenSearchDescription/os:Url');
        $this->assertCount(1, $urls);
        $this->assertSame(self::ACQUISITION_TYPE, (string) $urls[0]['type']);

        $template = (string) $urls[0]['template'];
        $this->assertStringStartsWith('http', $template);
        $this->assertStringContainsString('{searchTerms}', $template);
        $this->assertSame(route('opds.search').'?q={searchTerms}', $template);

        $this->assertNotEmpty($xml->xpath('/os:OpenSearchDescription/os:ShortName'));
    }

    public function test_search_feed_matches_azerbaijani_and_persian_text_and_escapes_xml(): void
    {
        $azerbaijani = $this->catalogBook(['title' => 'Azərbaycan & Kitab <script>', 'slug' => 'az-search']);
        $this->catalogFile($azerbaijani, 'epub');

        $persian = $this->catalogBook(['title' => 'کتاب فارسی', 'slug' => 'fa-search']);
        $this->catalogFile($persian, 'pdf');

        $other = $this->catalogBook(['title' => 'Unrelated Story', 'slug' => 'unrelated-search']);
        $this->catalogFile($other, 'pdf');

        $azResponse = $this->get('/opds/search?q='.rawurlencode('Azərbaycan'));

        $azResponse->assertOk();
        $azResponse->assertHeader('Content-Type', self::ACQUISITION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($azResponse->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('Azərbaycan & Kitab <script>', (string) $xml->xpath('/a:feed/a:entry/a:title')[0]);
        $this->assertSame('1', (string) $xml->xpath('/a:feed/os:totalResults')[0]);

        // XML special characters are escaped in the serialized document.
        $this->assertStringContainsString('Azərbaycan &amp; Kitab &lt;script&gt;', $azResponse->getContent());
        $this->assertStringNotContainsString('<script>', $azResponse->getContent());
        $azResponse->assertDontSee('Unrelated Story');

        $faResponse = $this->get('/opds/search?q='.rawurlencode('کتاب'));

        $faResponse->assertOk();

        $xml = $this->parse($faResponse->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('کتاب فارسی', (string) $xml->xpath('/a:feed/a:entry/a:title')[0]);
        $faResponse->assertDontSee('Azərbaycan');
    }

    public function test_search_feed_preserves_the_query_in_pagination_and_returns_an_empty_feed(): void
    {
        for ($i = 1; $i <= 51; $i++) {
            $bookId = $this->catalogBook(['title' => sprintf('Searchable %02d', $i), 'slug' => 'searchable-'.$i]);
            $this->catalogFile($bookId, 'epub');
        }

        $first = $this->get('/opds/search?q='.rawurlencode('Searchable'));

        $first->assertOk();

        $xml = $this->parse($first->getContent());

        $this->assertCount(50, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame(
            route('opds.search').'?q=Searchable&page=2',
            (string) $xml->xpath('/a:feed/a:link[@rel="next"]')[0]['href']
        );

        $second = $this->get('/opds/search?q='.rawurlencode('Searchable').'&page=2');

        $second->assertOk();

        $xml = $this->parse($second->getContent());

        $this->assertCount(1, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame(
            route('opds.search').'?q=Searchable&page=1',
            (string) $xml->xpath('/a:feed/a:link[@rel="previous"]')[0]['href']
        );

        // A search that matches nothing is still a valid, empty acquisition feed.
        $empty = $this->get('/opds/search?q='.rawurlencode('No Such Book'));

        $empty->assertOk();
        $empty->assertHeader('Content-Type', self::ACQUISITION_TYPE.'; charset=UTF-8');

        $xml = $this->parse($empty->getContent());

        $this->assertCount(0, $xml->xpath('/a:feed/a:entry'));
        $this->assertSame('0', (string) $xml->xpath('/a:feed/os:totalResults')[0]);
        $this->assertCount(1, $xml->xpath('/a:feed/a:link[@rel="first"]'));
        $this->assertCount(1, $xml->xpath('/a:feed/a:link[@rel="last"]'));
    }

    private function parse(string $content): SimpleXMLElement
    {
        $xml = simplexml_load_string($content);
        $this->assertNotFalse($xml, 'The OPDS response body must be valid XML.');

        $xml->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        $xml->registerXPathNamespace('opds', 'http://opds-spec.org/2010/catalog');
        $xml->registerXPathNamespace('dc', 'http://purl.org/dc/terms/');
        $xml->registerXPathNamespace('os', 'http://a9.com/-/spec/opensearch/1.1/');

        return $xml;
    }

    /**
     * @return array<string, array{type: string, href: string}>
     */
    private function linksByRel(SimpleXMLElement $entry): array
    {
        $links = [];

        foreach ($entry->link as $link) {
            $links[(string) $link['rel']] = [
                'type' => (string) $link['type'],
                'href' => (string) $link['href'],
            ];
        }

        return $links;
    }

    private function entryForTitle(SimpleXMLElement $xml, string $title): SimpleXMLElement
    {
        foreach ($xml->xpath('/a:feed/a:entry') as $entry) {
            if ((string) $entry->title === $title) {
                return $entry;
            }
        }

        $this->fail('Expected an entry titled "'.$title.'".');
    }

    private function jpegBytes(): string
    {
        return base64_decode(
            '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD3+iiigD//2Q=='
        );
    }

    private function gifBytes(): string
    {
        return base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
    }
}
