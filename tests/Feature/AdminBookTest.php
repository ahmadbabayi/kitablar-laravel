<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Book;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminBookTest extends TestCase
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

    public function test_index_lists_and_filters_books(): void
    {
        $admin = $this->adminUser();

        $published = $this->catalogBook(['title' => 'Published One', 'status' => 'published']);
        $draft = $this->catalogBook(['title' => 'Draft One', 'status' => 'draft']);
        $featured = $this->catalogBook(['title' => 'Featured One', 'status' => 'published', 'featured' => 1]);
        $deleted = $this->catalogBook(['title' => 'Deleted One', 'status' => 'published']);
        DB::table('books')->where('id', $deleted)->update(['deleted_at' => now()]);

        $this->actingAs($admin)
            ->get('/admin/books')
            ->assertOk()
            ->assertSee('Published One')
            ->assertSee('Draft One')
            ->assertSee('Featured One')
            ->assertDontSee('Deleted One');

        $this->actingAs($admin)
            ->get('/admin/books?status=draft')
            ->assertOk()
            ->assertSee('Draft One')
            ->assertDontSee('Published One');

        $this->actingAs($admin)
            ->get('/admin/books?featured=1')
            ->assertOk()
            ->assertSee('Featured One')
            ->assertDontSee('Published One');

        $this->actingAs($admin)
            ->get('/admin/books?status=deleted')
            ->assertOk()
            ->assertSee('Deleted One')
            ->assertDontSee('Published One');

        $this->actingAs($admin)
            ->get('/admin/books?q=Published')
            ->assertOk()
            ->assertSee('Published One')
            ->assertDontSee('Draft One');

        $this->assertDatabaseHas('books', ['id' => $published]);
        $this->assertDatabaseHas('books', ['id' => $draft]);
        $this->assertDatabaseHas('books', ['id' => $featured]);
    }

    public function test_create_validates_and_records_an_audit_entry(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post('/admin/books', [])
            ->assertSessionHasErrors(['title', 'status']);

        $this->assertSame(0, Book::query()->count());

        $this->actingAs($admin)
            ->post('/admin/books', [
                'title' => 'New Book',
                'slug' => '',
                'status' => 'draft',
                'description' => 'A description',
            ])
            ->assertRedirect();

        $book = Book::query()->firstOrFail();

        $this->assertSame('new-book', $book->slug);
        $this->assertSame($admin->id, $book->created_by_user_id);
        $this->assertFalse($book->featured);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'book.created',
            'auditable_type' => Book::class,
            'auditable_id' => $book->id,
        ]);
    }

    public function test_slug_is_generated_uniquely_and_duplicate_slug_is_rejected(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->post('/admin/books', [
            'title' => 'Same Title',
            'status' => 'draft',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/books', [
            'title' => 'Same Title',
            'status' => 'draft',
        ])->assertRedirect();

        $slugs = Book::query()->orderBy('id')->pluck('slug')->all();

        $this->assertSame(['same-title', 'same-title-2'], $slugs);

        $this->actingAs($admin)
            ->put('/admin/books/'.Book::query()->orderByDesc('id')->first()->id, [
                'title' => 'Second',
                'slug' => 'same-title',
                'status' => 'draft',
            ])
            ->assertSessionHasErrors('slug');
    }

    public function test_update_publish_unpublish_and_feature_actions(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Mutable', 'status' => 'draft']);

        $this->actingAs($admin)
            ->put('/admin/books/'.$bookId, [
                'title' => 'Renamed',
                'slug' => 'renamed',
                'status' => 'draft',
            ])
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertDatabaseHas('books', ['id' => $bookId, 'title' => 'Renamed', 'slug' => 'renamed']);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/publish')
            ->assertRedirect();

        $this->assertDatabaseHas('books', ['id' => $bookId, 'status' => 'published']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'book.published', 'auditable_id' => $bookId]);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/feature')
            ->assertRedirect();

        $this->assertDatabaseHas('books', ['id' => $bookId, 'featured' => 1]);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/unpublish')
            ->assertRedirect();

        $this->assertDatabaseHas('books', ['id' => $bookId, 'status' => 'draft']);
    }

    public function test_get_routes_do_not_mutate_books(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Stable', 'status' => 'draft', 'featured' => 0]);

        $this->actingAs($admin)->get('/admin/books')->assertOk();
        $this->actingAs($admin)->get('/admin/books/'.$bookId)->assertOk();
        $this->actingAs($admin)->get('/admin/books/'.$bookId.'/edit')->assertOk();
        $this->actingAs($admin)->get('/admin/books/'.$bookId.'/delete')->assertOk();

        $this->assertDatabaseHas('books', [
            'id' => $bookId,
            'status' => 'draft',
            'featured' => 0,
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_delete_is_recoverable_and_restore_returns_the_book(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Disposable', 'status' => 'published']);
        $this->catalogFile($bookId, 'pdf');
        $this->catalogCover($bookId);

        $this->actingAs($admin)
            ->delete('/admin/books/'.$bookId)
            ->assertRedirect(route('admin.books.index'));

        $this->assertSoftDeleted('books', ['id' => $bookId]);
        $this->assertDatabaseHas('book_files', ['book_id' => $bookId]);
        $this->assertDatabaseHas('book_images', ['book_id' => $bookId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'book.deleted', 'auditable_id' => $bookId]);

        $this->actingAs($admin)
            ->post('/admin/books/'.$bookId.'/restore')
            ->assertRedirect(route('admin.books.show', $bookId));

        $this->assertNotSoftDeleted('books', ['id' => $bookId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'book.restored', 'auditable_id' => $bookId]);
    }

    public function test_audit_log_records_actor_and_action_without_private_storage_paths(): void
    {
        $admin = $this->adminUser();
        $bookId = $this->catalogBook(['title' => 'Audited', 'status' => 'draft']);

        $this->actingAs($admin)->post('/admin/books/'.$bookId.'/publish');

        $log = AuditLog::query()->where('action', 'book.published')->firstOrFail();

        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame(Book::class, $log->auditable_type);
        $this->assertSame($bookId, $log->auditable_id);
        $this->assertStringNotContainsString('books/legacy', (string) $log->details);
    }
}
