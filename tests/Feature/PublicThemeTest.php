<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class PublicThemeTest extends TestCase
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

    public function test_public_pages_render_dark_by_default_regardless_of_device(): void
    {
        foreach (['/', '/books', route('about'), route('login')] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('data-theme="dark"', false);
        }
    }

    public function test_public_navigation_offers_dark_light_and_system_with_dark_selected(): void
    {
        $xpath = $this->xpathFor($this->get('/')->getContent());

        $control = $xpath->query('//nav[@aria-label="Primary"]//*[@data-theme-control]');
        $this->assertSame(1, $control->length, 'Theme control is missing from the shared primary navigation.');

        foreach (['dark' => 'Dark', 'light' => 'Light', 'system' => 'System'] as $value => $label) {
            $buttons = $xpath->query(
                '//*[@data-theme-control]//button[@data-theme-option="'.$value.'"]'
            );

            $this->assertSame(1, $buttons->length, "Missing the {$value} theme option.");

            $button = $buttons->item(0);

            $this->assertSame($label, trim($button->textContent));
            $this->assertSame(
                $value === 'dark' ? 'true' : 'false',
                $button->getAttribute('aria-pressed'),
                "The {$value} option has the wrong pressed state.",
            );
        }
    }

    public function test_theme_bootstrap_runs_in_the_head_before_the_body(): void
    {
        $html = $this->get('/')->getContent();

        $script = strpos($html, 'kitablar-theme');
        $head = strpos($html, '</head>');
        $body = strpos($html, '<body');

        $this->assertNotFalse($script, 'Theme bootstrap is missing from the public layout.');
        $this->assertNotFalse($body);
        $this->assertLessThan($head, $script, 'Theme bootstrap must run inside the head.');
        $this->assertLessThan($body, $script, 'Theme bootstrap must run before the body is parsed.');

        // Dark is the fallback when storage is empty, invalid or unavailable.
        $this->assertStringContainsString("var preference = 'dark';", $html);
        $this->assertStringContainsString("document.documentElement.setAttribute('data-theme', preference);", $html);
    }

    public function test_theme_css_prefers_an_explicit_choice_and_keeps_a_device_fallback(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('@custom-variant dark', $css);
        $this->assertStringContainsString("[data-theme='dark']", $css);
        $this->assertStringContainsString(':not([data-theme=\'light\'])', $css);
        $this->assertStringContainsString('@media (prefers-color-scheme: dark)', $css);
        $this->assertStringContainsString('color-scheme: dark', $css);

        // Lesson article dark styles follow the theme instead of the raw media
        // query, so they stay dark on a light device.
        $this->assertStringContainsString('@variant dark', $css);
    }

    public function test_admin_panel_uses_the_shared_theme_and_control(): void
    {
        $response = $this->actingAs($this->adminUser())->get(route('admin.dashboard'));

        $response->assertOk();
        // The admin panel now shares the public theme: dark by default, the
        // same Dark / Light / System control, and the same storage key.
        $response->assertSee('data-theme="dark"', false);
        $response->assertSee('data-theme-control', false);
        $response->assertSee('kitablar-theme', false);
    }

    public function test_reader_frame_is_not_touched_by_the_public_theme(): void
    {
        $bookId = $this->catalogBook(['title' => 'Theme Frame', 'slug' => 'theme-frame']);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());

        $response = $this->get('/books/theme-frame/read/'.$fileId.'/frame');

        $response->assertOk();
        $response->assertDontSee('data-theme-control', false);
        $response->assertDontSee('kitablar-theme', false);
        $response->assertSee('prefers-color-scheme: dark', false);
    }

    public function test_opds_responses_are_not_themed(): void
    {
        $bookId = $this->catalogBook(['title' => 'OPDS Book', 'slug' => 'opds-theme-book']);
        $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/book.pdf');

        $response = $this->get(route('opds.index'));

        $response->assertOk();
        $response->assertDontSee('data-theme', false);
        $response->assertDontSee('data-theme-control', false);
    }

    private function xpathFor(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        $dom->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }
}
