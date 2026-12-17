<?php

namespace Tests\Feature;

use App\Models\BookImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminBookImageTest extends TestCase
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

    public function test_add_image_button_and_form_are_scoped_inside_the_covers_section(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Scoped Image Target']);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId)
            ->assertOk()
            ->assertSeeInOrder(['Covers and images', 'Add image', 'Send to Telegram'])
            ->assertSee('href="'.route('admin.books.images.create', $bookId).'"', false);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId.'/images/create')
            ->assertOk()
            ->assertSee('Scoped Image Target')
            ->assertSee('action="'.route('admin.books.images.store', $bookId).'"', false)
            ->assertDontSee('name="book_id"', false);
    }

    public function test_cover_row_shows_filename_and_manage_link_without_an_inline_preview(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Cover Row Book']);

        $coverId = $this->catalogCover($bookId, 'books/legacy/'.$bookId.'/cover-art.png');

        $galleryPath = 'books/legacy/'.$bookId.'/gallery.png';
        $this->storeAsset($galleryPath, $this->pngBytes());
        $galleryId = (int) DB::table('book_images')->insertGetId([
            'book_id' => $bookId,
            'role' => 'gallery',
            'path' => $galleryPath,
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);

        $response = $this->actingAs($admin)->get('/admin/books/'.$bookId);

        $response->assertOk()
            // The cover is listed by filename with its management link.
            ->assertSee('cover-art.png')
            ->assertSee(route('admin.files.show', ['cover', $coverId]), false)
            // The cover is not previewed inline; gallery thumbnails still render.
            ->assertDontSee(route('admin.files.preview', ['cover', $coverId]), false)
            ->assertSee(route('admin.files.preview', ['gallery', $galleryId]), false)
            ->assertSee('Gallery #'.$galleryId);
    }

    public function test_uploading_a_supplementary_image_stores_it_privately_and_shows_a_preview(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Gallery Book']);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/images', [
                'upload' => $this->uploadedFile('photo.png', $this->pngBytes(), 'image/png'),
                'alt_text' => 'A synthetic gallery image',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $image = BookImage::query()->firstOrFail();

        $this->assertSame('gallery', $image->role);
        $this->assertSame($bookId, $image->book_id);
        $this->assertSame('A synthetic gallery image', $image->alt_text);
        $this->assertStringStartsWith('books/legacy/'.$bookId.'/', $image->path);
        $this->assertTrue(Storage::disk('local')->exists($image->path));
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'file.uploaded',
            'auditable_id' => $image->id,
        ]);

        $this->actingAs($admin)
            ->get('/admin/books/'.$bookId)
            ->assertOk()
            ->assertSee('Gallery #'.$image->id)
            ->assertSee(route('admin.files.preview', ['gallery', $image->id]), false);

        $this->assertDatabaseMissing('book_images', ['book_id' => $bookId, 'role' => 'cover']);
    }

    public function test_supplementary_upload_ignores_a_conflicting_book_id_and_role(): void
    {
        $admin = $this->adminUser();
        $target = $this->catalogBook(['title' => 'Route Target']);
        $other = $this->catalogBook(['title' => 'Conflicting Book']);

        // A crafted request cannot attach the image to another book or turn it
        // into a cover; the routed book and the gallery role win.
        $this->actingAs($admin)
            ->post('/admin/books/'.$target.'/images', [
                'book_id' => $other,
                'role' => 'cover',
                'upload' => $this->uploadedFile('scoped.png', $this->pngBytes(), 'image/png'),
            ])
            ->assertRedirect(route('admin.books.show', $target));

        $image = BookImage::query()->firstOrFail();

        $this->assertSame($target, $image->book_id);
        $this->assertSame('gallery', $image->role);
        $this->assertDatabaseMissing('book_images', ['book_id' => $other]);
    }

    public function test_invalid_image_uploads_are_rejected_without_a_record(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Reject Images']);

        // Disallowed file type.
        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/images', [
                'upload' => $this->uploadedFile('setup.exe', "MZ\x00binary", 'application/octet-stream'),
            ])
            ->assertSessionHasErrors('upload');

        // Declared as a PNG but the bytes are not a valid image.
        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/images', [
                'upload' => $this->uploadedFile('fake.png', 'not really an image', 'image/png'),
            ])
            ->assertSessionHasErrors('upload');

        $this->assertDatabaseCount('book_images', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_supplementary_upload_preserves_an_existing_cover(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Cover Kept']);

        $coverId = $this->catalogCover($bookId);
        $cover = BookImage::query()->findOrFail($coverId);
        $coverPath = $cover->path;
        $coverThumbnail = $cover->thumbnail_path;

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/images', [
                'upload' => $this->uploadedFile('extra.png', $this->pngBytes(), 'image/png'),
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $cover->refresh();

        $this->assertSame('cover', $cover->role);
        $this->assertSame($coverPath, $cover->path);
        $this->assertSame($coverThumbnail, $cover->thumbnail_path);
        $this->assertSame(1, BookImage::query()->where('book_id', $bookId)->where('role', 'cover')->count());
        $this->assertSame(1, BookImage::query()->where('book_id', $bookId)->where('role', 'gallery')->count());
    }

    public function test_supplementary_upload_does_not_create_a_cover_when_none_exists(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'No Cover Book']);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/images', [
                'upload' => $this->uploadedFile('only.png', $this->pngBytes(), 'image/png'),
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertDatabaseHas('book_images', ['book_id' => $bookId, 'role' => 'gallery']);
        $this->assertDatabaseMissing('book_images', ['book_id' => $bookId, 'role' => 'cover']);
        $this->assertSame(0, BookImage::query()->where('book_id', $bookId)->where('role', 'cover')->count());
    }

    public function test_gallery_image_preview_is_served_privately_to_admins_only(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Preview Gallery']);

        $path = 'books/legacy/'.$bookId.'/gallery.png';
        $this->storeAsset($path, $this->pngBytes());

        $imageId = (int) DB::table('book_images')->insertGetId([
            'book_id' => $bookId,
            'role' => 'gallery',
            'path' => $path,
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);

        $this->get('/admin/files/gallery/'.$imageId.'/preview')->assertRedirect(route('login'));
        $this->actingAs($member)->get('/admin/files/gallery/'.$imageId.'/preview')->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/files/gallery/'.$imageId.'/preview')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_non_admins_cannot_access_book_image_routes(): void
    {
        $member = $this->memberUser();
        $bookId = $this->catalogBook(['title' => 'Restricted Images']);

        $this->get('/admin/books/'.$bookId.'/images/create')->assertRedirect(route('login'));
        $this->post('/admin/books/'.$bookId.'/images', [])->assertRedirect(route('login'));

        $this->actingAs($member)->get('/admin/books/'.$bookId.'/images/create')->assertForbidden();
        $this->actingAs($member)->post('/admin/books/'.$bookId.'/images', [
            'upload' => $this->uploadedFile('denied.png', $this->pngBytes(), 'image/png'),
        ])->assertForbidden();

        $this->assertDatabaseCount('book_images', 0);
    }

    private function uploadedFile(string $name, string $contents, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kitablar-upload');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, $mime, null, true);
    }
}
