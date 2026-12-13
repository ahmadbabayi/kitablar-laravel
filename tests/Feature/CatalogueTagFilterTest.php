<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CatalogueTagFilterTest extends TestCase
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

    public function test_book_detail_tags_link_to_the_catalog_filtered_by_tag_id(): void
    {
        $bookId = $this->catalogBook(['title' => 'Tagged Book', 'slug' => 'tagged-book']);
        $tagId = $this->catalogTag('History');
        $this->attachTag($bookId, $tagId);

        $response = $this->get('/books/tagged-book');

        $response->assertOk();
        $response->assertSee('History');
        $response->assertSee(route('books.index', ['tag' => $tagId]), false);
    }

    public function test_tag_filter_matches_the_exact_tag_even_when_names_are_the_same(): void
    {
        $firstTag = $this->catalogTag('Shared Name');
        $secondTag = $this->catalogTag('Shared Name');

        $firstBook = $this->catalogBook(['title' => 'First Tagged', 'slug' => 'first-tagged']);
        $secondBook = $this->catalogBook(['title' => 'Second Tagged', 'slug' => 'second-tagged']);
        $this->attachTag($firstBook, $firstTag);
        $this->attachTag($secondBook, $secondTag);

        $first = $this->get('/books?tag='.$firstTag);

        $first->assertOk();
        $first->assertSee('First Tagged');
        $first->assertDontSee('Second Tagged');
        $this->assertSame(1, $first->viewData('books')->total());

        $second = $this->get('/books?tag='.$secondTag);

        $second->assertOk();
        $second->assertSee('Second Tagged');
        $second->assertDontSee('First Tagged');
        $this->assertSame(1, $second->viewData('books')->total());
    }

    public function test_tag_filter_excludes_non_public_books(): void
    {
        $tagId = $this->catalogTag('Public Tag');

        $visible = $this->catalogBook(['title' => 'Visible Tagged', 'slug' => 'visible-tagged']);
        $hidden = $this->catalogBook([
            'title' => 'Hidden Tagged',
            'slug' => 'hidden-tagged',
            'status' => 'draft',
        ]);

        $this->attachTag($visible, $tagId);
        $this->attachTag($hidden, $tagId);

        $response = $this->get('/books?tag='.$tagId);

        $response->assertOk();
        $response->assertSee('Visible Tagged');
        $response->assertDontSee('Hidden Tagged');
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_tag_filter_is_retained_across_pagination(): void
    {
        $tagId = $this->catalogTag('Paged Tag');

        for ($i = 1; $i <= 25; $i++) {
            $bookId = $this->catalogBook([
                'title' => sprintf('Tag Match %02d', $i),
                'slug' => 'tag-match-'.$i,
            ]);
            $this->attachTag($bookId, $tagId);
        }

        $first = $this->get('/books?tag='.$tagId);

        $first->assertOk();
        $first->assertSee('Tag Match 01');
        $first->assertSee('Tag Match 24');
        $first->assertDontSee('Tag Match 25');
        $first->assertSee('tag='.$tagId, false);

        $second = $this->get('/books?tag='.$tagId.'&page=2');

        $second->assertOk();
        $second->assertSee('Tag Match 25');
        $second->assertDontSee('Tag Match 01');
        $second->assertSee('tag='.$tagId, false);
    }

    public function test_tag_filter_is_preserved_when_changing_other_filters_and_can_be_cleared(): void
    {
        $languageId = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');
        $tagId = $this->catalogTag('Filtered Tag');
        $bookId = $this->catalogBook([
            'title' => 'Preserved Tagged',
            'slug' => 'preserved-tagged',
            'language_id' => $languageId,
        ]);
        $this->attachTag($bookId, $tagId);

        $response = $this->get('/books?tag='.$tagId.'&q=Preserved&lang=az-Latn&format=pdf');

        $response->assertOk();
        $response->assertSee('Filtered by tag');
        $response->assertSee('name="tag" value="'.$tagId.'"', false);
        $response->assertSee('Clear tag');
        $response->assertSee(e(route('books.index', [
            'q' => 'Preserved',
            'lang' => 'az-Latn',
            'format' => 'pdf',
        ])), false);
    }
}
