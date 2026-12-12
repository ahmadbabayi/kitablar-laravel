<?php

namespace Tests\Feature;

use App\Models\BookFile;
use App\Models\BookImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminFileTest extends TestCase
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

    public function test_index_lists_files_and_images(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'File Book']);
        $fileId = $this->catalogFile($bookId, 'pdf', null, 'manual.pdf');
        $imageId = $this->catalogCover($bookId);

        $this->actingAs($admin)
            ->get('/admin/files')
            ->assertOk()
            ->assertSee('manual.pdf')
            ->assertSee('File Book');

        $this->actingAs($admin)
            ->get('/admin/files?type=file')
            ->assertOk()
            ->assertSee('manual.pdf')
            ->assertDontSee('Cover #'.$imageId);

        $this->actingAs($admin)
            ->get('/admin/files?type=cover')
            ->assertOk()
            ->assertSee('Cover #'.$imageId)
            ->assertDontSee('manual.pdf');

        $this->actingAs($admin)
            ->get('/admin/files?format=pdf')
            ->assertOk()
            ->assertSee('manual.pdf');

        $this->assertDatabaseHas('book_files', ['id' => $fileId]);
    }

    public function test_upload_valid_pdf_stores_privately_and_audits(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Upload Target']);

        $this->actingAs($admin)
            ->post('/admin/files', [
                'book_id' => $bookId,
                'kind' => 'file',
                'upload' => $this->uploadedFile('guide.pdf', $this->pdfBytes(), 'application/pdf'),
                'original_name' => 'Guide.pdf',
            ])
            ->assertRedirect();

        $file = BookFile::query()->firstOrFail();

        $this->assertSame($bookId, $file->book_id);
        $this->assertSame('pdf', $file->format);
        $this->assertSame('Guide.pdf', $file->original_name);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertTrue(Storage::disk('local')->exists($file->path));
        $this->assertStringStartsWith('books/legacy/'.$bookId.'/files/', $file->path);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'file.uploaded',
            'auditable_id' => $file->id,
        ]);
    }

    public function test_executable_and_apk_uploads_are_rejected(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Reject Target']);

        foreach (['setup.exe', 'app.apk'] as $name) {
            $this->actingAs($admin)
                ->post('/admin/files', [
                    'book_id' => $bookId,
                    'kind' => 'file',
                    'upload' => $this->uploadedFile($name, "MZ\x00binary", 'application/octet-stream'),
                ])
                ->assertSessionHasErrors('upload');
        }

        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_thumbnail_must_belong_to_the_selected_book(): void
    {
        $admin = $this->adminUser();
        $bookA = $this->catalogBook(['title' => 'Book A']);
        $bookB = $this->catalogBook(['title' => 'Book B']);
        $imageA = $this->catalogCover($bookA);
        $originalThumbnail = BookImage::query()->findOrFail($imageA)->thumbnail_path;

        $this->actingAs($admin)
            ->post('/admin/files', [
                'book_id' => $bookB,
                'kind' => 'thumbnail',
                'image_id' => $imageA,
                'upload' => $this->uploadedFile('thumb.png', $this->pngBytes(), 'image/png'),
            ])
            ->assertSessionHasErrors('image_id');

        $this->assertSame($originalThumbnail, BookImage::query()->findOrFail($imageA)->thumbnail_path);
    }

    public function test_upload_image_and_thumbnail(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Image Book']);

        $this->actingAs($admin)
            ->post('/admin/files', [
                'book_id' => $bookId,
                'kind' => 'gallery',
                'upload' => $this->uploadedFile('photo.png', $this->pngBytes(), 'image/png'),
                'alt_text' => 'Synthetic image',
            ])
            ->assertRedirect();

        $image = BookImage::query()->firstOrFail();
        $this->assertSame('gallery', $image->role);
        $this->assertSame('Synthetic image', $image->alt_text);

        $this->actingAs($admin)
            ->post('/admin/files', [
                'book_id' => $bookId,
                'kind' => 'thumbnail',
                'image_id' => $image->id,
                'upload' => $this->uploadedFile('thumb.png', $this->pngBytes(), 'image/png'),
            ])
            ->assertRedirect(route('admin.files.show', ['thumbnail', $image->id]));

        $this->assertNotNull($image->fresh()->thumbnail_path);
    }

    public function test_replace_switches_record_and_removes_unreferenced_old_bytes(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Replace Book']);

        $this->actingAs($admin)->post('/admin/files', [
            'book_id' => $bookId,
            'kind' => 'file',
            'upload' => $this->uploadedFile('first.pdf', $this->pdfBytes('first'), 'application/pdf'),
        ]);

        $file = BookFile::query()->firstOrFail();
        $oldPath = $file->path;

        $this->actingAs($admin)
            ->post('/admin/files/file/'.$file->id.'/replace', [
                'upload' => $this->uploadedFile('second.pdf', $this->pdfBytes('second'), 'application/pdf'),
            ])
            ->assertRedirect(route('admin.files.show', ['file', $file->id]));

        $file->refresh();

        $this->assertNotSame($oldPath, $file->path);
        $this->assertSame('second.pdf', $file->original_name);
        $this->assertFalse(Storage::disk('local')->exists($oldPath));
        $this->assertTrue(Storage::disk('local')->exists($file->path));
        $this->assertDatabaseHas('audit_logs', ['action' => 'file.replaced', 'auditable_id' => $file->id]);
    }

    public function test_delete_removes_record_and_bytes(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Delete Book']);

        $this->actingAs($admin)->post('/admin/files', [
            'book_id' => $bookId,
            'kind' => 'file',
            'upload' => $this->uploadedFile('remove.pdf', $this->pdfBytes(), 'application/pdf'),
        ]);

        $file = BookFile::query()->firstOrFail();
        $path = $file->path;

        $this->actingAs($admin)
            ->delete('/admin/files/file/'.$file->id)
            ->assertRedirect(route('admin.files.index'));

        $this->assertDatabaseMissing('book_files', ['id' => $file->id]);
        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->assertDatabaseHas('audit_logs', ['action' => 'file.deleted']);
    }

    public function test_preview_and_download_require_an_administrator(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Preview Book']);
        $this->storeAsset('books/legacy/'.$bookId.'/files/preview.pdf', $this->pdfBytes());
        $fileId = $this->catalogFile($bookId, 'pdf', 'books/legacy/'.$bookId.'/files/preview.pdf', 'preview.pdf');

        $this->get('/admin/files/file/'.$fileId.'/preview')->assertRedirect(route('login'));
        $this->actingAs($member)->get('/admin/files/file/'.$fileId.'/preview')->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/files/file/'.$fileId.'/preview')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($admin)
            ->get('/admin/files/file/'.$fileId.'/download')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_storage_failure_leaves_no_database_record(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Broken Storage']);

        config(['filesystems.disks.local.root' => '/proc/kitablar-unwritable']);
        Storage::forgetDisk('local');

        try {
            $this->actingAs($admin)->post('/admin/files', [
                'book_id' => $bookId,
                'kind' => 'file',
                'upload' => $this->uploadedFile('fail.pdf', $this->pdfBytes(), 'application/pdf'),
            ]);
        } catch (\Throwable) {
            // The storage adapter throws before the record is written.
        }

        $this->assertDatabaseCount('book_files', 0);
        $this->assertDatabaseCount('audit_logs', 0);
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
