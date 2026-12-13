<?php

namespace Tests\Feature;

use App\Models\BookFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminBookFileTest extends TestCase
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

    public function test_book_files_page_lists_only_the_routed_books_files(): void
    {
        $admin = $this->adminUser();
        $alpha = $this->catalogBook(['title' => 'Alpha Book']);
        $beta = $this->catalogBook(['title' => 'Beta Book']);
        $this->catalogFile($alpha, 'pdf', null, 'alpha.pdf');
        $this->catalogFile($beta, 'pdf', null, 'beta.pdf');

        $this->actingAs($admin)
            ->get('/admin/books/'.$alpha.'/files')
            ->assertOk()
            ->assertSee('Alpha Book')
            ->assertSee('alpha.pdf')
            ->assertDontSee('beta.pdf');

        $this->actingAs($admin)
            ->get('/admin/books/'.$beta.'/files')
            ->assertOk()
            ->assertSee('Beta Book')
            ->assertSee('beta.pdf')
            ->assertDontSee('alpha.pdf');
    }

    public function test_upload_form_shows_the_book_title_without_a_book_selector(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Scoped Upload Target']);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/files/create')
            ->assertOk()
            ->assertSee('Scoped Upload Target')
            ->assertSee('action="'.route('admin.books.files.store', $bookId).'"', false)
            ->assertDontSee('name="book_id"', false);
    }

    public function test_upload_attaches_to_the_routed_book_even_when_a_conflicting_book_id_is_submitted(): void
    {
        $admin = $this->adminUser();
        $target = $this->catalogBook(['title' => 'Route Target']);
        $other = $this->catalogBook(['title' => 'Conflicting Book']);

        $this->actingAs($admin)
            ->post('/admin/books/'.$target.'/files', [
                'book_id' => $other,
                'kind' => 'cover',
                'upload' => $this->uploadedFile('scoped.pdf', $this->pdfBytes(), 'application/pdf'),
                'original_name' => 'Scoped.pdf',
            ])
            ->assertRedirect(route('admin.books.files.index', $target));

        $file = BookFile::query()->firstOrFail();

        $this->assertSame($target, $file->book_id);
        $this->assertSame('Scoped.pdf', $file->original_name);
        $this->assertDatabaseMissing('book_files', ['book_id' => $other]);
        $this->assertTrue(Storage::disk('local')->exists($file->path));
        $this->assertStringStartsWith('books/legacy/'.$target.'/files/', $file->path);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'file.uploaded',
            'auditable_id' => $file->id,
        ]);
    }

    public function test_scoped_upload_rejects_disallowed_file_types(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Validation Target']);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/files', [
                'upload' => $this->uploadedFile('setup.exe', "MZ\x00binary", 'application/octet-stream'),
            ])
            ->assertSessionHasErrors('upload');

        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_non_admins_cannot_access_book_file_routes(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Restricted Book']);

        $this->get('/admin/books/'.$bookId.'/files')->assertRedirect(route('login'));
        $this->get('/admin/books/'.$bookId.'/files/create')->assertRedirect(route('login'));
        $this->post('/admin/books/'.$bookId.'/files', [])->assertRedirect(route('login'));

        $this->actingAs($member)->get('/admin/books/'.$bookId.'/files')->assertForbidden();
        $this->actingAs($member)->get('/admin/books/'.$bookId.'/files/create')->assertForbidden();
        $this->actingAs($member)->post('/admin/books/'.$bookId.'/files', [
            'upload' => $this->uploadedFile('denied.pdf', $this->pdfBytes(), 'application/pdf'),
        ])->assertForbidden();

        $this->assertDatabaseCount('book_files', 0);
    }

    private function uploadedFile(string $name, string $contents, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kitablar-upload');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function pdfBytes(string $marker = 'synthetic'): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n".$marker;
    }
}
