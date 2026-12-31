<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminThemeTest extends TestCase
{
    use CreatesAdminFixtures;
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_admin_defaults_to_dark_and_bootstraps_the_theme_before_the_body(): void
    {
        $html = $this->actingAs($this->adminUser())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        // The static attribute keeps the first paint dark even if the script
        // cannot run at all.
        $this->assertStringContainsString('data-theme="dark"', $html);

        $script = strpos($html, 'kitablar-theme');
        $head = strpos($html, '</head>');
        $body = strpos($html, '<body');

        $this->assertNotFalse($script, 'The admin layout is missing the shared theme bootstrap.');
        $this->assertNotFalse($body);
        $this->assertNotFalse($head);
        $this->assertLessThan($head, $script, 'The theme bootstrap must run inside the head.');
        $this->assertLessThan($body, $script, 'The theme bootstrap must run before the body is parsed.');

        // Same default and same storage key as the public site.
        $this->assertStringContainsString("var preference = 'dark';", $html);
        $this->assertStringContainsString("getItem('kitablar-theme')", $html);
        $this->assertStringContainsString("document.documentElement.setAttribute('data-theme', preference);", $html);
    }

    public function test_the_admin_and_public_bootstraps_are_identical(): void
    {
        $admin = $this->actingAs($this->adminUser())->get(route('admin.dashboard'))->getContent();
        $public = $this->get('/')->getContent();

        foreach ([
            "var preference = 'dark';",
            "getItem('kitablar-theme')",
            "document.documentElement.setAttribute('data-theme', preference);",
            "stored === 'dark' || stored === 'light' || stored === 'system'",
        ] as $needle) {
            $this->assertStringContainsString($needle, $admin, 'The admin bootstrap diverged: '.$needle);
            $this->assertStringContainsString($needle, $public, 'The public bootstrap diverged: '.$needle);
        }
    }

    public function test_admin_theme_control_offers_dark_light_system_with_dark_pressed(): void
    {
        $xpath = $this->xpathFor(
            $this->actingAs($this->adminUser())->get(route('admin.dashboard'))->getContent()
        );

        $control = $xpath->query('//*[@data-theme-control]');
        $this->assertSame(1, $control->length, 'The admin theme control is missing or duplicated.');

        $group = $control->item(0);
        $this->assertSame('Theme', $group->getAttribute('aria-label'));
        $this->assertSame('group', $group->getAttribute('role'));

        foreach (['dark' => 'Dark', 'light' => 'Light', 'system' => 'System'] as $value => $label) {
            $buttons = $xpath->query('//*[@data-theme-control]//button[@data-theme-option="'.$value.'"]');

            $this->assertSame(1, $buttons->length, "Missing the {$value} theme option.");

            $button = $buttons->item(0);

            $this->assertSame($label, trim($button->textContent));
            $this->assertSame(
                $value === 'dark' ? 'true' : 'false',
                $button->getAttribute('aria-pressed'),
                "The {$value} option has the wrong pressed state.",
            );
            // Native buttons are keyboard focusable without extra scripting.
            $this->assertSame('button', $button->getAttribute('type'));
        }
    }

    public function test_representative_admin_list_pages_render_the_shared_theme(): void
    {
        $admin = $this->adminUser();

        foreach ([
            route('admin.dashboard'),
            route('admin.books.index'),
            route('admin.authors.index'),
            route('admin.users.index'),
            route('admin.files.index'),
        ] as $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk()
                ->assertSee('data-theme="dark"', false)
                ->assertSee('data-theme-control', false)
                ->assertSee('kitablar-theme', false);
        }
    }

    public function test_book_form_and_confirmation_screens_render_the_shared_theme(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Themed Book', 'slug' => 'themed-book']);

        $edit = $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/edit')
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('data-theme-control', false)
            // The author input and its candidate control are still present.
            ->assertSee('name="authors"', false)
            ->assertSee('id="authors"', false);

        $this->assertStringContainsString('bg-white', $edit->getContent());
        $this->assertStringContainsString('dark:bg-stone-950', $edit->getContent());

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/delete')
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('data-theme-control', false);
    }

    public function test_reader_frame_still_follows_the_device_without_the_admin_theme(): void
    {
        $bookId = $this->catalogBook(['title' => 'Frame Untouched', 'slug' => 'frame-untouched']);
        $fileId = $this->catalogFile($bookId, 'epub', 'books/legacy/'.$bookId.'/files/book.epub');
        $this->storeAsset('books/legacy/'.$bookId.'/files/book.epub', $this->epubBytes());

        $this->get('/books/frame-untouched/read/'.$fileId.'/frame')
            ->assertOk()
            ->assertDontSee('data-theme-control', false)
            ->assertDontSee('kitablar-theme', false)
            ->assertSee('prefers-color-scheme: dark', false);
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
