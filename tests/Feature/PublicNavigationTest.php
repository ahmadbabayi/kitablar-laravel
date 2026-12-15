<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class PublicNavigationTest extends TestCase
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

    public function test_guest_public_navigation_contains_login_and_register_links(): void
    {
        $this->catalogBook([
            'title' => 'Navigation Book',
            'slug' => 'navigation-book',
        ]);

        foreach (['/', '/books', '/books/navigation-book'] as $path) {
            $response = $this->get($path);

            $response->assertOk();

            $xpath = $this->xpathFor($response->getContent());

            $login = $xpath->query('//nav[@aria-label="Primary"]//a[@href="'.route('login').'"]');
            $register = $xpath->query('//nav[@aria-label="Primary"]//a[@href="'.route('register').'"]');

            $this->assertSame(1, $login->length, 'Missing login link in public navigation on '.$path);
            $this->assertSame(1, $register->length, 'Missing registration link in public navigation on '.$path);
            $this->assertSame('Log in', trim($login->item(0)->textContent));
            $this->assertSame('Register', trim($register->item(0)->textContent));
        }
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
