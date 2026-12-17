<?php

namespace Tests\Feature;

use App\Content\LessonRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class LessonPagesTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    /**
     * The reading order fixed by the source blog: oldest first, with the two
     * morphology lessons kept separate.
     *
     * @var list<string>
     */
    private const EXPECTED_ORDER = [
        'mugaddime',
        'istilahlar',
        'vahidler',
        'fonetika',
        'leksika',
        'morfologiya-1',
        'morfologiya-2',
        'sintaksis',
        'menbeler',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_homepage_shows_the_persian_lessons_section_and_links_to_the_index(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('آموزش صحیح و اصولی زبان ترکی آذربایجانی');
        $response->assertSee('ترکی آذربایجانی و ترکی استانبولی دو زبان خویشاوند اما متمایزند');
        $response->assertSee('مشاهدهٔ فهرست درس‌ها');
        $response->assertSee('href="'.route('lessons.index').'"', false);

        // The lessons section is Persian, right aligned.
        $response->assertSee('lang="fa"', false);
        $response->assertSee('dir="rtl"', false);

        // The homepage links to Kitablar's own index, never the external blog.
        $response->assertDontSee('torkiaz.blogix.ir');

        // The old intro-area label was replaced by the dedicated section.
        $response->assertDontSee('آموزش زبان ترکی آذربایجانی');
    }

    public function test_homepage_persian_lessons_section_follows_browse_by_language_when_languages_are_shown(): void
    {
        $this->catalogLanguage('en', 'English', 'ltr');

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Browse by language');
        $response->assertSeeInOrder([
            'Browse by language',
            'آموزش صحیح و اصولی زبان ترکی آذربایجانی',
            'مشاهدهٔ فهرست درس‌ها',
        ]);
    }

    public function test_homepage_persian_lessons_section_is_shown_when_no_languages_exist(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('Browse by language');
        $response->assertSee('آموزش صحیح و اصولی زبان ترکی آذربایجانی');
        $response->assertSee('مشاهدهٔ فهرست درس‌ها');
    }

    public function test_lesson_index_lists_every_lesson_in_reading_order(): void
    {
        $response = $this->get(route('lessons.index'));

        $response->assertOk();
        $response->assertSee('آموزش زبان ترکی آذربایجانی');

        $lessons = $response->viewData('lessons');

        $this->assertSame(
            self::EXPECTED_ORDER,
            array_column($lessons, 'slug')
        );

        $response->assertSee('مقدمه یادگیری ترکی آذربایجانی');
        $response->assertSee('مراجع و منابع زبان ترکی آذربایجانی');

        // The two same-titled morphology lessons are both listed, unmerged.
        $response->assertSee(route('lessons.show', ['lesson' => 'morfologiya-1']), false);
        $response->assertSee(route('lessons.show', ['lesson' => 'morfologiya-2']), false);
    }

    public function test_lesson_page_shows_the_article_its_source_link_and_rtl_direction(): void
    {
        $response = $this->get(route('lessons.show', ['lesson' => 'mugaddime']));

        $response->assertOk();
        $response->assertSee('مقدمه یادگیری ترکی آذربایجانی');
        $response->assertSee('درس 1 از 9');
        $response->assertSee(route('lessons.index'), false);

        // Original post is retained on the lesson.
        $repository = $this->app->make(LessonRepository::class);
        $response->assertSee($repository->find('mugaddime')['source_url'], false);

        // The article is Persian, right aligned.
        $response->assertSee('lang="fa"', false);
        $response->assertSee('dir="rtl"', false);

        // Full prose is present, not a homepage excerpt.
        $response->assertSee('بیشمار علاقمند به یادگیری زبان ترکی آذربایجانی');
    }

    public function test_lesson_examples_are_marked_as_latin(): void
    {
        $response = $this->get(route('lessons.show', ['lesson' => 'sintaksis']));

        $response->assertOk();
        $response->assertSee('lang="az-Latn"', false);
        $response->assertSee('dir="ltr"', false);
    }

    public function test_lesson_navigation_links_previous_and_next_in_order(): void
    {
        $first = $this->get(route('lessons.show', ['lesson' => 'mugaddime']));
        $first->assertOk();
        $first->assertSee('درس بعدی');
        $first->assertDontSee('درس قبلی');
        $this->assertNull($first->viewData('previous'));
        $this->assertSame('istilahlar', $first->viewData('next')['slug']);

        $middle = $this->get(route('lessons.show', ['lesson' => 'leksika']));
        $middle->assertOk();
        $middle->assertSee('درس قبلی');
        $middle->assertSee('درس بعدی');
        $this->assertSame('fonetika', $middle->viewData('previous')['slug']);
        $this->assertSame('morfologiya-1', $middle->viewData('next')['slug']);

        $last = $this->get(route('lessons.show', ['lesson' => 'menbeler']));
        $last->assertOk();
        $last->assertSee('درس قبلی');
        $last->assertDontSee('درس بعدی');
        $this->assertSame('sintaksis', $last->viewData('previous')['slug']);
        $this->assertNull($last->viewData('next'));
    }

    public function test_lesson_order_is_oldest_first_and_preserves_same_day_posts(): void
    {
        $response = $this->get(route('lessons.index'));

        $lessons = $response->viewData('lessons');
        $published = array_column($lessons, 'published_at');

        $sorted = $published;
        sort($sorted);

        $this->assertSame($sorted, $published, 'Lessons must be published oldest first.');

        $this->assertSame('2024-11-20T22:28+03:30', $lessons[0]['published_at']);
        $this->assertSame('2024-11-24T23:35+03:30', $lessons[8]['published_at']);
    }

    public function test_unknown_lesson_slug_is_not_found(): void
    {
        $this->get('/learn/azerbaijani/not-a-lesson')->assertNotFound();
    }

    public function test_imported_content_is_rendered_without_raw_source_html(): void
    {
        $repository = $this->app->make(LessonRepository::class);

        foreach (self::EXPECTED_ORDER as $slug) {
            $html = $repository->find($slug)['html'];

            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringNotContainsString('class="PostContent"', $html);
            $this->assertStringNotContainsString('<img', $html);
        }
    }
}
