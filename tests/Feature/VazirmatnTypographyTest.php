<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class VazirmatnTypographyTest extends TestCase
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

    public function test_vazirmatn_is_self_hosted_licensed_and_declared_with_a_swap(): void
    {
        $font = resource_path('fonts/vazirmatn/Vazirmatn-Variable.woff2');
        $license = resource_path('fonts/vazirmatn/OFL.txt');

        $this->assertFileExists($font);
        $this->assertFileExists($license);
        $this->assertSame('wOF2', substr((string) file_get_contents($font), 0, 4));

        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('@font-face', $css);
        $this->assertStringContainsString("font-family: 'Vazirmatn'", $css);
        $this->assertStringContainsString('font-display: swap', $css);
        $this->assertStringContainsString('unicode-range:', $css);

        // Self-hosted only: the source must be Kitablar's own bundled file.
        $this->assertStringContainsString('fonts/vazirmatn/Vazirmatn-Variable.woff2', $css);
        $this->assertStringNotContainsString('local(', $css);
        $this->assertStringNotContainsString('url(http', $css);
        $this->assertStringNotContainsString('url(//', $css);
    }

    public function test_vazirmatn_leads_the_shared_sans_stack_and_the_trial_class_is_gone(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        // Arabic-script glyphs resolve to Vazirmatn; Latin text and ASCII digits
        // fall through to Instrument Sans because of the @font-face unicode-range.
        $this->assertMatchesRegularExpression(
            "/--font-sans:\\s*'Vazirmatn',\\s*'Instrument Sans'/",
            $css,
        );

        // The one-off trial class is redundant now that the stack is shared.
        $this->assertStringNotContainsString('.font-arabic', $css);
    }

    public function test_legacy_font_arabic_class_is_absent_from_the_ui_surfaces(): void
    {
        $this->catalogBook([
            'title' => 'کتاب نمونه',
            'slug' => 'kitab-numune',
        ]);

        foreach ([
            '/',
            '/books',
            '/books/kitab-numune',
            route('lessons.index'),
            route('lessons.show', ['lesson' => 'mugaddime']),
            route('contact.show'),
            route('login'),
        ] as $url) {
            $this->get($url)->assertOk()->assertDontSee('font-arabic', false);
        }
    }

    public function test_book_page_keeps_its_language_and_direction_markup(): void
    {
        $languageId = $this->catalogLanguage('az-Arab', 'Azərbaycanca (ərəb əlifbası)', 'rtl');

        $this->catalogBook([
            'title' => 'کتاب',
            'slug' => 'kitab-rtl',
            'language_id' => $languageId,
        ]);

        $this->get('/books/kitab-rtl')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('lang="az-Arab"', false);
    }
}
