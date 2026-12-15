<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class AdminSubmissionReviewTest extends TestCase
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

    protected function tearDown(): void
    {
        Book::flushEventListeners();

        parent::tearDown();
    }

    public function test_pending_submission_appears_in_the_review_queue(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser(['username' => 'queue-member']);
        $book = $this->submit($member, ['title' => 'Queue Submission']);

        $this->actingAs($admin)
            ->get('/admin/submissions')
            ->assertOk()
            ->assertSee('Queue Submission')
            ->assertSee('queue-member')
            ->assertSee('revision '.$book->revision);
    }

    public function test_admin_can_approve_a_pending_submission(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Approve Me']);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertRedirect(route('admin.submissions.index'));

        $book->refresh();

        $this->assertSame('published', $book->status);
        $this->assertSame(Book::REVIEW_APPROVED, $book->review_status);
        $this->assertSame($admin->id, $book->reviewed_by_user_id);
        $this->assertNotNull($book->reviewed_at);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'book.submission_approved',
            'auditable_id' => $book->id,
        ]);

        $this->get('/books/'.$book->slug)->assertOk()->assertSee('Approve Me');
    }

    public function test_admin_can_reject_a_pending_submission(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Reject Me']);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/reject', [
                'revision' => $book->revision,
                'note' => 'Please add a description.',
            ])
            ->assertRedirect(route('admin.submissions.index'));

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_REJECTED, $book->review_status);
        $this->assertSame('Please add a description.', $book->moderation_note);
        $this->assertSame($admin->id, $book->reviewed_by_user_id);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'book.submission_rejected',
            'auditable_id' => $book->id,
        ]);

        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    /**
     * Sequential regression: the member edit completes before the approval
     * request starts. The deterministic interleaving test below covers the
     * read-then-write race.
     */
    public function test_stale_approval_after_member_edit_is_rejected(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Original Revision']);

        $openedRevision = $book->revision;

        // The member changes the submission after the admin opened the review
        // page, which increments the revision.
        $this->actingAs($member)
            ->put('/account/submissions/'.$book->id, [
                'title' => 'Changed Revision',
                'slug' => $book->slug,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $openedRevision])
            ->assertSessionHasErrors('revision');

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertNotSame($openedRevision, $book->revision);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    /**
     * Sequential regression: the upload finishes before the approval request
     * starts. The upload's file row and revision bump commit together, so the
     * approval's old revision no longer matches.
     */
    public function test_stale_approval_after_member_file_upload_is_rejected(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Upload Revision']);
        $openedRevision = $book->revision;

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile('new.pdf', $this->pdfBytes(), 'application/pdf'),
            ])
            ->assertRedirect(route('account.submissions.edit', $book->id));

        $book->refresh();

        $this->assertNotSame($openedRevision, $book->revision);
        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $openedRevision])
            ->assertSessionHasErrors('revision');

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'book.submission_approved',
            'auditable_id' => $book->id,
        ]);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    /**
     * Sequential regression: the removal finishes before the approval request
     * starts. The row delete and revision bump commit together, so the
     * approval's old revision no longer matches.
     */
    public function test_stale_approval_after_member_file_removal_is_rejected(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Removal Revision']);

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile('remove.pdf', $this->pdfBytes(), 'application/pdf'),
            ])
            ->assertRedirect(route('account.submissions.edit', $book->id));

        $book->refresh();
        $file = $book->files()->firstOrFail();
        $openedRevision = $book->revision;

        $this->actingAs($member)
            ->delete('/account/submissions/'.$book->id.'/files/'.$file->id)
            ->assertRedirect(route('account.submissions.edit', $book->id));

        $book->refresh();

        $this->assertNotSame($openedRevision, $book->revision);
        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $openedRevision])
            ->assertSessionHasErrors('revision');

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'book.submission_approved',
            'auditable_id' => $book->id,
        ]);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    /**
     * Deterministic interleaving: the member edit commits after the approval
     * controller has read the submission but before its conditional UPDATE
     * runs. The UPDATE must match zero rows and must not record a successful
     * approval.
     */
    public function test_approval_is_rejected_when_a_member_edit_interleaves_after_the_review_read(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Interleaved Original']);
        $openedRevision = $book->revision;
        $interleaved = false;

        Book::retrieved(function (Book $retrieved) use (&$interleaved, $book): void {
            if ($interleaved || $retrieved->id !== $book->id) {
                return;
            }

            $interleaved = true;

            // This stands in for the member's edit committing at the exact
            // point between the admin controller's read and its UPDATE.
            Book::query()
                ->whereKey($book->id)
                ->update([
                    'title' => 'Interleaved Changed',
                    'status' => 'draft',
                    'review_status' => Book::REVIEW_PENDING,
                    'submitted_at' => now(),
                    'reviewed_at' => null,
                    'reviewed_by_user_id' => null,
                    'moderation_note' => null,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);
        });

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $openedRevision])
            ->assertSessionHasErrors('revision');

        $this->assertTrue($interleaved, 'The interleaving hook did not run.');

        $book->refresh();

        $this->assertSame('Interleaved Changed', $book->title);
        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertSame($openedRevision + 1, $book->revision);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'book.submission_approved',
            'auditable_id' => $book->id,
        ]);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    public function test_generic_admin_publish_does_not_bypass_review(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Needs Review']);

        $this->actingAs($admin)
            ->post('/admin/books/'.$book->id.'/publish')
            ->assertSessionHasErrors('book');

        $this->assertSame('draft', $book->fresh()->status);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    public function test_admin_edit_cannot_publish_a_pending_submission(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Edit Guard']);

        $this->actingAs($admin)
            ->put('/admin/books/'.$book->id, [
                'title' => 'Edit Guard',
                'slug' => $book->slug,
                'status' => 'published',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame('draft', $book->fresh()->status);
    }

    /**
     * Deterministic interleaving: a member edit lands after route model
     * binding resolved an approved submission but before the generic publish
     * UPDATE runs. The publish must re-check the current review state.
     */
    public function test_generic_admin_publish_rejects_a_stale_route_bound_submission(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Stale Publish']);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertRedirect();

        $book->refresh();
        $this->assertSame('published', $book->status);

        $interleaved = false;

        Book::retrieved(function (Book $retrieved) use (&$interleaved, $book): void {
            if ($interleaved || $retrieved->id !== $book->id) {
                return;
            }

            $interleaved = true;

            Book::query()
                ->whereKey($book->id)
                ->update([
                    'status' => 'draft',
                    'review_status' => Book::REVIEW_PENDING,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);
        });

        $this->actingAs($admin)
            ->post('/admin/books/'.$book->id.'/publish')
            ->assertSessionHasErrors('book');

        $this->assertTrue($interleaved, 'The interleaving hook did not run.');

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    /**
     * Deterministic interleaving for the admin edit form: the route-bound
     * model is approved, but a member edit moves the submission back to
     * pending before the edit's publish UPDATE runs.
     */
    public function test_admin_edit_publish_rejects_a_stale_route_bound_submission(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Stale Edit Publish']);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertRedirect();

        $book->refresh();
        $this->assertSame('published', $book->status);

        $interleaved = false;

        Book::retrieved(function (Book $retrieved) use (&$interleaved, $book): void {
            if ($interleaved || $retrieved->id !== $book->id) {
                return;
            }

            $interleaved = true;

            Book::query()
                ->whereKey($book->id)
                ->update([
                    'status' => 'draft',
                    'review_status' => Book::REVIEW_PENDING,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);
        });

        $this->actingAs($admin)
            ->put('/admin/books/'.$book->id, [
                'title' => 'Stale Edit Publish',
                'slug' => $book->slug,
                'status' => 'published',
            ])
            ->assertSessionHasErrors('status');

        $this->assertTrue($interleaved, 'The interleaving hook did not run.');

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    public function test_approving_a_removed_submission_is_refused(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Removed Before Approval']);

        $this->actingAs($member)->delete('/account/submissions/'.$book->id)->assertRedirect();

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertSessionHasErrors('revision');

        $this->assertSame('draft', $book->fresh()->status);
        $this->assertNotNull($book->fresh()->removed_at);
    }

    public function test_admin_restore_of_a_soft_deleted_submission_returns_it_to_pending(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Deleted Submission']);

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertRedirect();

        $this->assertSame('published', $book->fresh()->status);

        $this->actingAs($admin)
            ->delete('/admin/books/'.$book->id)
            ->assertRedirect(route('admin.books.index'));

        $this->assertSoftDeleted('books', ['id' => $book->id]);

        $this->actingAs($admin)
            ->post('/admin/books/'.$book->id.'/restore')
            ->assertRedirect(route('admin.books.show', $book->id));

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertNull($book->removed_at);
    }

    public function test_non_admins_cannot_access_review_routes(): void
    {
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Protected Review']);

        $this->post('/logout')->assertRedirect(route('home'));

        $this->get('/admin/submissions')->assertRedirect(route('login'));
        $this->post('/admin/submissions/'.$book->id.'/approve', ['revision' => 0])->assertRedirect(route('login'));

        $this->actingAs($member)->get('/admin/submissions')->assertForbidden();
        $this->actingAs($member)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertForbidden();
        $this->actingAs($member)
            ->post('/admin/submissions/'.$book->id.'/reject', ['revision' => $book->revision])
            ->assertForbidden();

        $this->assertSame('draft', $book->fresh()->status);
    }

    private function submit(User $member, array $overrides = []): Book
    {
        $this->actingAs($member)
            ->post('/account/submissions', array_merge([
                'title' => 'Submission',
                'slug' => '',
                'description' => 'A member submission.',
            ], $overrides))
            ->assertRedirect(route('account.submissions.index'));

        return Book::query()->latest('id')->firstOrFail();
    }

    private function uploadedFile(string $name, string $contents, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kitablar-upload');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function pdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\nsynthetic";
    }
}
