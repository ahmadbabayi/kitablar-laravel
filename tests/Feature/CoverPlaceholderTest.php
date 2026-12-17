<?php

namespace Tests\Feature;

use App\Models\Book;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestView;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class CoverPlaceholderTest extends TestCase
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

    public function test_placeholder_shows_title_and_author_without_an_icon(): void
    {
        $bookId = $this->catalogBook(['title' => 'A Distinctive Title', 'slug' => 'distinctive']);
        $authorId = $this->catalogPerson('A Distinctive Author');
        $this->attachAuthor($bookId, $authorId);

        $view = $this->placeholder($bookId);

        $view->assertSee('A Distinctive Title');
        $view->assertSee('A Distinctive Author');
        $view->assertSee('No cover available');

        // Typography only: the old book icon is gone and no illustration replaces it.
        $view->assertDontSee('<svg', false);

        // The visible title/author duplicate the card heading, so they are hidden
        // from assistive technology while the short status stays available.
        $view->assertSee('aria-hidden="true"', false);

        // The placeholder still fills the existing cover frame.
        $view->assertSee('h-full w-full', false);

        $this->assertSame(2, substr_count((string) $view, '<p'));
    }

    public function test_placeholder_shows_only_the_title_when_no_author_is_recorded(): void
    {
        $bookId = $this->catalogBook(['title' => 'Solo Title', 'slug' => 'solo']);

        $view = $this->placeholder($bookId);

        $view->assertSee('Solo Title');
        $view->assertDontSee('<svg', false);

        $this->assertSame(1, substr_count((string) $view, '<p'));
    }

    public function test_placeholder_supports_a_long_rtl_title(): void
    {
        $languageId = $this->catalogLanguage('fa', 'Persian', 'rtl');

        $longTitle = 'عنوان بسیار طولانی برای بررسی چیدمان کاور در حالت راست به چپ';

        $bookId = $this->catalogBook([
            'title' => $longTitle,
            'slug' => 'rtl-long',
            'language_id' => $languageId,
        ]);

        $authorId = $this->catalogPerson('نویسنده نمونه');
        $this->attachAuthor($bookId, $authorId);

        $view = $this->placeholder($bookId);

        $view->assertSee('dir="rtl"', false);
        $view->assertSee('lang="fa"', false);
        $view->assertSee($longTitle);
        $view->assertSee('نویسنده نمونه');

        // Long titles must be allowed to wrap rather than clip or overflow.
        $view->assertSee('break-words', false);
    }

    public function test_placeholder_reads_as_a_designed_jacket_not_a_centered_panel(): void
    {
        $bookId = $this->catalogBook(['title' => 'Jacket Title', 'slug' => 'jacket']);
        $authorId = $this->catalogPerson('Jacket Author');
        $this->attachAuthor($bookId, $authorId);

        $view = $this->placeholder($bookId);

        // Deep emerald jacket with a tone-on-tone gradient in both themes.
        $view->assertSee('bg-linear-to-br', false);
        $view->assertSee('from-emerald-700', false);
        $view->assertSee('to-emerald-950', false);
        $view->assertSee('dark:from-emerald-800', false);
        $view->assertSee('dark:to-emerald-950', false);

        // Shaded spine on the logical start edge and a thin inset rule for depth.
        $view->assertSee('start-0', false);
        $view->assertSee('w-2', false);
        $view->assertSee('border-emerald-100/20', false);

        // Editorial layout: start-aligned text, title first, author last.
        $view->assertSee('text-start', false);
        $view->assertDontSee('text-center', false);
        $view->assertSee('justify-between', false);
        $view->assertSee('line-clamp-4', false);
        $view->assertSee('line-clamp-2', false);
    }

    public function test_cover_frame_without_a_cover_renders_the_placeholder_instead_of_an_image(): void
    {
        $bookId = $this->catalogBook(['title' => 'No Cover Frame', 'slug' => 'no-cover-frame']);

        $view = $this->cover($bookId);

        $view->assertSee('aspect-[2/3]', false);
        $view->assertSee('No cover available');
        $view->assertDontSee('<img', false);
    }

    public function test_cover_frame_with_a_real_cover_still_renders_an_image_and_keeps_its_aspect_ratio(): void
    {
        $bookId = $this->catalogBook(['title' => 'With Cover Frame', 'slug' => 'with-cover-frame']);
        $this->catalogCover($bookId);

        $view = $this->cover($bookId);

        $view->assertSee('aspect-[2/3]', false);
        $view->assertSee('<img', false);
        $view->assertSee(route('books.cover.thumbnail', 'with-cover-frame'), false);
    }

    private function placeholder(int $bookId): TestView
    {
        return $this->view('books.partials.placeholder', ['book' => Book::query()->findOrFail($bookId)]);
    }

    private function cover(int $bookId): TestView
    {
        return $this->view('books.partials.cover', [
            'book' => Book::query()->findOrFail($bookId),
            'thumbnail' => true,
            'alt' => '',
        ]);
    }
}
