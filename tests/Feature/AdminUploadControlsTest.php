<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminUploadControlsTest extends TestCase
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

    public function test_book_file_and_image_upload_forms_render_labeled_file_inputs(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Upload Controls']);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/files/create')
            ->assertOk()
            ->assertSee('for="upload"', false)
            ->assertSee('id="upload"', false)
            ->assertSee('name="upload"', false)
            ->assertSee('class="file-input"', false);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/images/create')
            ->assertOk()
            ->assertSee('for="upload"', false)
            ->assertSee('id="upload"', false)
            ->assertSee('name="upload"', false)
            ->assertSee('class="file-input"', false);
    }

    public function test_admin_files_create_and_replace_forms_render_labeled_file_inputs(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Library Files']);
        $fileId = $this->catalogFile($bookId, 'pdf', null, 'library.pdf');

        $this->actingAs($admin)
            ->get('/admin/files/create')
            ->assertOk()
            ->assertSee('for="upload"', false)
            ->assertSee('id="upload"', false)
            ->assertSee('name="upload"', false)
            ->assertSee('class="file-input"', false);

        $this->actingAs($admin)
            ->get('/admin/files/file/'.$fileId)
            ->assertOk()
            ->assertSee('for="replace-upload"', false)
            ->assertSee('id="replace-upload"', false)
            ->assertSee('name="upload"', false)
            ->assertSee('class="file-input"', false);
    }
}
