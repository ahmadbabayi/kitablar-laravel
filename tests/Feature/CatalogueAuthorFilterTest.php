<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CatalogueAuthorFilterTest extends TestCase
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

    public function test_book_detail_links_each_author_separately(): void
    {
        $bookId = $this->catalogBook(['title' => 'Multi Author Book', 'slug' => 'multi-author-book']);
        $firstAuthor = $this->catalogPerson('First Author');
        $secondAuthor = $this->catalogPerson('Second Author');
        $this->attachAuthor($bookId, $firstAuthor, 0);
        $this->attachAuthor($bookId, $secondAuthor, 1);

        $response = $this->get('/books/multi-author-book');

        $response->assertOk();
        $response->assertSee('First Author');
        $response->assertSee('Second Author');
        $response->assertSee(route('books.index', ['author' => $firstAuthor]), false);
        $response->assertSee(route('books.index', ['author' => $secondAuthor]), false);
    }

    public function test_author_filter_matches_the_exact_person_even_when_names_are_the_same(): void
    {
        $firstAuthor = $this->catalogPerson('Same Name');
        $secondAuthor = $this->catalogPerson('Same Name');

        $firstBook = $this->catalogBook(['title' => 'First Author Book', 'slug' => 'first-author-book']);
        $secondBook = $this->catalogBook(['title' => 'Second Author Book', 'slug' => 'second-author-book']);
        $this->attachAuthor($firstBook, $firstAuthor);
        $this->attachAuthor($secondBook, $secondAuthor);

        $first = $this->get('/books?author='.$firstAuthor);

        $first->assertOk();
        $first->assertSee('First Author Book');
        $first->assertDontSee('Second Author Book');
        $this->assertSame(1, $first->viewData('books')->total());

        $second = $this->get('/books?author='.$secondAuthor);

        $second->assertOk();
        $second->assertSee('Second Author Book');
        $second->assertDontSee('First Author Book');
        $this->assertSame(1, $second->viewData('books')->total());
    }

    public function test_author_filter_excludes_books_where_the_person_is_only_a_translator(): void
    {
        $person = $this->catalogPerson('Role Person');
        $authorBook = $this->catalogBook(['title' => 'Author Role Book', 'slug' => 'author-role-book']);
        $translatorBook = $this->catalogBook(['title' => 'Translator Role Book', 'slug' => 'translator-role-book']);
        $this->attachAuthor($authorBook, $person);
        $this->attachTranslator($translatorBook, $person);

        $response = $this->get('/books?author='.$person);

        $response->assertOk();
        $response->assertSee('Author Role Book');
        $response->assertDontSee('Translator Role Book');
        $this->assertSame(1, $response->viewData('books')->total());

        $translatorOnly = $this->catalogPerson('Translator Only');
        $this->attachTranslator($translatorBook, $translatorOnly);

        $translatorResponse = $this->get('/books?author='.$translatorOnly);

        $translatorResponse->assertOk();
        $translatorResponse->assertDontSee('Translator Role Book');
        $this->assertSame(0, $translatorResponse->viewData('books')->total());
    }

    public function test_author_filter_excludes_non_public_books(): void
    {
        $author = $this->catalogPerson('Public Author');

        $visible = $this->catalogBook(['title' => 'Visible Author Book', 'slug' => 'visible-author-book']);
        $hidden = $this->catalogBook([
            'title' => 'Hidden Author Book',
            'slug' => 'hidden-author-book',
            'status' => 'draft',
        ]);
        $this->attachAuthor($visible, $author);
        $this->attachAuthor($hidden, $author);

        $response = $this->get('/books?author='.$author);

        $response->assertOk();
        $response->assertSee('Visible Author Book');
        $response->assertDontSee('Hidden Author Book');
        $this->assertSame(1, $response->viewData('books')->total());
    }

    public function test_author_filter_is_retained_across_pagination(): void
    {
        $author = $this->catalogPerson('Paged Author');

        for ($i = 1; $i <= 25; $i++) {
            $bookId = $this->catalogBook([
                'title' => sprintf('Author Match %02d', $i),
                'slug' => 'author-match-'.$i,
            ]);
            $this->attachAuthor($bookId, $author);
        }

        $first = $this->get('/books?author='.$author);

        $first->assertOk();
        $first->assertSee('Author Match 01');
        $first->assertSee('Author Match 24');
        $first->assertDontSee('Author Match 25');
        $first->assertSee('author='.$author, false);

        $second = $this->get('/books?author='.$author.'&page=2');

        $second->assertOk();
        $second->assertSee('Author Match 25');
        $second->assertDontSee('Author Match 01');
        $second->assertSee('author='.$author, false);
    }

    public function test_author_filter_is_preserved_when_changing_or_clearing_other_filters(): void
    {
        $languageId = $this->catalogLanguage('az-Latn', 'Azerbaijani (Latin script)', 'ltr');
        $tagId = $this->catalogTag('Filtered Tag');
        $author = $this->catalogPerson('Filtered Author');
        $bookId = $this->catalogBook([
            'title' => 'Preserved Author Book',
            'slug' => 'preserved-author-book',
            'language_id' => $languageId,
        ]);
        $this->attachAuthor($bookId, $author);
        $this->attachTag($bookId, $tagId);
        $this->catalogFile($bookId, 'pdf');

        $response = $this->get('/books?author='.$author.'&tag='.$tagId.'&q=Preserved&lang=az-Latn&format=pdf');

        $response->assertOk();
        $response->assertSee('Filtered by author');
        $response->assertSee('name="author" value="'.$author.'"', false);
        $response->assertSee('Clear author');
        $response->assertSee(e(route('books.index', [
            'q' => 'Preserved',
            'lang' => 'az-Latn',
            'format' => 'pdf',
            'tag' => $tagId,
        ])), false);
        $response->assertSee(e(route('books.index', [
            'lang' => 'az-Latn',
            'format' => 'pdf',
            'tag' => $tagId,
            'author' => $author,
        ])), false);
        $response->assertSee(e(route('books.index', [
            'q' => 'Preserved',
            'lang' => 'az-Latn',
            'format' => 'pdf',
            'author' => $author,
        ])), false);
    }
}
