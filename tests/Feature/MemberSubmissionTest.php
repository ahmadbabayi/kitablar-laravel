<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\Feature\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

class MemberSubmissionTest extends TestCase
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

    public function test_member_submission_forces_server_controlled_fields(): void
    {
        $member = $this->memberUser();
        $other = $this->memberUser();

        $this->actingAs($member)
            ->post('/account/submissions', [
                'title' => 'Member Book',
                'slug' => '',
                'description' => 'Submitted by a member.',
                'created_by_user_id' => $other->id,
                'status' => 'published',
                'review_status' => Book::REVIEW_APPROVED,
                'is_member_submission' => '0',
                'featured' => '1',
            ])
            ->assertRedirect(route('account.submissions.index'));

        $book = Book::query()->firstOrFail();

        $this->assertSame($member->id, $book->created_by_user_id);
        $this->assertTrue($book->is_member_submission);
        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertFalse($book->featured);
        $this->assertSame(0, $book->revision);
        $this->assertNotNull($book->submitted_at);
    }

    public function test_pending_submission_and_files_are_hidden_from_every_public_surface(): void
    {
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Hidden Pending Book']);

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile('pending.pdf', $this->pdfBytes(), 'application/pdf'),
                'original_name' => 'pending.pdf',
            ])
            ->assertRedirect(route('account.submissions.edit', $book->id));

        $book->refresh();
        $file = $book->files()->firstOrFail();

        $this->assertTrue(Storage::disk('local')->exists($file->path));

        $this->get('/books/'.$book->slug)->assertNotFound();
        $this->get('/books')->assertOk()->assertDontSee('Hidden Pending Book');
        $this->get('/')->assertOk()->assertDontSee('Hidden Pending Book');
        $this->get('/opds')->assertOk()->assertDontSee('Hidden Pending Book');
        $this->get('/books/'.$book->slug.'/files/'.$file->id)->assertNotFound();
        $this->get('/books/'.$book->slug.'/read/'.$file->id)->assertNotFound();

        $signed = URL::temporarySignedRoute(
            'books.reader.content',
            now()->addMinutes(30),
            ['slug' => $book->slug, 'file' => $file->id]
        );

        $this->get($signed)->assertNotFound();
    }

    public function test_member_cannot_manage_another_members_submission_or_a_catalog_book(): void
    {
        $owner = $this->memberUser();
        $intruder = $this->memberUser();

        $submission = $this->submit($owner, ['title' => 'Owned Submission']);

        $this->actingAs($intruder)->get('/account/submissions/'.$submission->id.'/edit')->assertForbidden();
        $this->actingAs($intruder)->put('/account/submissions/'.$submission->id, [
            'title' => 'Hijacked',
        ])->assertForbidden();
        $this->actingAs($intruder)->delete('/account/submissions/'.$submission->id)->assertForbidden();
        $this->actingAs($intruder)->post('/account/submissions/'.$submission->id.'/files', [
            'upload' => $this->uploadedFile('intruder.pdf', $this->pdfBytes(), 'application/pdf'),
        ])->assertForbidden();

        // A catalogue row created by the same member must still be off limits
        // because it lacks the server-controlled submission marker.
        $catalogue = $this->catalogBook([
            'title' => 'Existing Catalogue Book',
            'created_by_user_id' => $owner->id,
            'is_member_submission' => 0,
        ]);

        $this->actingAs($owner)->get('/account/submissions/'.$catalogue.'/edit')->assertForbidden();
        $this->actingAs($owner)->put('/account/submissions/'.$catalogue, [
            'title' => 'Changed Catalogue Book',
        ])->assertForbidden();

        $this->assertDatabaseHas('books', ['id' => $submission->id, 'title' => 'Owned Submission']);
        $this->assertDatabaseHas('books', ['id' => $catalogue, 'title' => 'Existing Catalogue Book']);
    }

    public function test_editing_a_published_submission_hides_it_and_returns_it_to_pending(): void
    {
        $member = $this->memberUser();
        $admin = $this->adminUser();
        $book = $this->submit($member, ['title' => 'Published Submission']);

        $this->approve($admin, $book);

        $book->refresh();
        $this->assertSame('published', $book->status);
        $this->assertSame(Book::REVIEW_APPROVED, $book->review_status);
        $this->get('/books/'.$book->slug)->assertOk();

        $this->actingAs($member)
            ->put('/account/submissions/'.$book->id, [
                'title' => 'Edited After Publication',
                'slug' => $book->slug,
            ])
            ->assertRedirect(route('account.submissions.index'));

        $book->refresh();

        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertSame(1, $book->revision);
        $this->assertNull($book->reviewed_at);
        $this->assertNull($book->reviewed_by_user_id);

        $this->get('/books/'.$book->slug)->assertNotFound();
    }

    public function test_reader_and_download_urls_issued_while_public_stop_working_after_member_edit(): void
    {
        $member = $this->memberUser();
        $admin = $this->adminUser();
        $book = $this->submit($member, ['title' => 'Public Then Edited']);

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile(
                    'book.epub',
                    $this->epubBytes('Public Then Edited'),
                    'application/epub+zip'
                ),
            ])
            ->assertRedirect(route('account.submissions.edit', $book->id));

        $book->refresh();
        $file = $book->files()->firstOrFail();

        $this->approve($admin, $book);
        $book->refresh();

        $signed = URL::temporarySignedRoute(
            'books.reader.content',
            now()->addMinutes(30),
            ['slug' => $book->slug, 'file' => $file->id]
        );
        $downloadUrl = route('books.files.download', [$book->slug, $file->id]);

        // Both URLs work while the submission is published.
        $this->get($signed)->assertOk();
        $this->get($downloadUrl)->assertOk();

        $this->actingAs($member)
            ->put('/account/submissions/'.$book->id, [
                'title' => 'Public Then Edited',
                'slug' => $book->slug,
            ])
            ->assertRedirect(route('account.submissions.index'));

        // Hiding the book invalidates both previously issued URLs.
        $this->get('/books/'.$book->slug)->assertNotFound();
        $this->get($signed)->assertNotFound();
        $this->get($downloadUrl)->assertNotFound();
    }

    public function test_member_removal_hides_the_book_and_admin_restore_returns_it_to_pending(): void
    {
        $member = $this->memberUser();
        $admin = $this->adminUser();
        $book = $this->submit($member, ['title' => 'Removable Submission']);

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile('removable.pdf', $this->pdfBytes(), 'application/pdf'),
            ])
            ->assertRedirect();

        $file = $book->files()->firstOrFail();

        $this->actingAs($member)
            ->delete('/account/submissions/'.$book->id)
            ->assertRedirect(route('account.submissions.index'));

        $book->refresh();

        $this->assertNotNull($book->removed_at);
        $this->assertSame('draft', $book->status);
        $this->assertTrue(Storage::disk('local')->exists($file->path));
        $this->assertDatabaseHas('book_files', ['id' => $file->id]);
        $this->get('/books/'.$book->slug)->assertNotFound();

        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/restore')
            ->assertRedirect(route('admin.submissions.index'));

        $book->refresh();

        $this->assertNull($book->removed_at);
        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);

        $this->actingAs($admin)
            ->get('/admin/submissions')
            ->assertOk()
            ->assertSee('Removable Submission');
    }

    public function test_file_upload_rolls_back_and_removes_the_stored_file_when_review_transition_fails(): void
    {
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Upload Failure']);
        $interleaved = false;

        Book::retrieved(function (Book $retrieved) use (&$interleaved, $book): void {
            if ($interleaved || $retrieved->id !== $book->id) {
                return;
            }

            $interleaved = true;

            // Simulate removal landing after the controller's ownership read
            // but before the upload's review transition runs.
            Book::query()
                ->whereKey($book->id)
                ->update(['removed_at' => now(), 'status' => 'draft', 'updated_at' => now()]);
        });

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile('rollback.pdf', $this->pdfBytes(), 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('submission');

        $this->assertTrue($interleaved, 'The interleaving hook did not run.');
        $this->assertDatabaseMissing('book_files', ['book_id' => $book->id]);
        $this->assertSame([], Storage::disk('local')->allFiles('books/legacy/'.$book->id.'/files'));
    }

    public function test_file_removal_rolls_back_when_review_transition_fails(): void
    {
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Removal Failure']);

        $this->actingAs($member)
            ->post('/account/submissions/'.$book->id.'/files', [
                'upload' => $this->uploadedFile('keep.pdf', $this->pdfBytes(), 'application/pdf'),
            ])
            ->assertRedirect();

        $book->refresh();
        $file = $book->files()->firstOrFail();
        $path = $file->path;
        $interleaved = false;

        Book::retrieved(function (Book $retrieved) use (&$interleaved, $book): void {
            if ($interleaved || $retrieved->id !== $book->id) {
                return;
            }

            $interleaved = true;

            Book::query()
                ->whereKey($book->id)
                ->update(['removed_at' => now(), 'status' => 'draft', 'updated_at' => now()]);
        });

        $this->actingAs($member)
            ->delete('/account/submissions/'.$book->id.'/files/'.$file->id)
            ->assertRedirect()
            ->assertSessionHasErrors('submission');

        $this->assertTrue($interleaved, 'The interleaving hook did not run.');
        $this->assertDatabaseHas('book_files', ['id' => $file->id]);
        $this->assertTrue(Storage::disk('local')->exists($path));
    }

    public function test_member_update_ignores_spoofed_owner_status_and_marker(): void
    {
        $member = $this->memberUser();
        $other = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Original Title']);

        $this->actingAs($member)
            ->put('/account/submissions/'.$book->id, [
                'title' => 'Updated Title',
                'slug' => $book->slug,
                'created_by_user_id' => $other->id,
                'status' => 'published',
                'review_status' => Book::REVIEW_APPROVED,
                'is_member_submission' => '0',
                'featured' => '1',
            ])
            ->assertRedirect(route('account.submissions.index'));

        $book->refresh();

        $this->assertSame($member->id, $book->created_by_user_id);
        $this->assertTrue($book->is_member_submission);
        $this->assertSame('draft', $book->status);
        $this->assertSame(Book::REVIEW_PENDING, $book->review_status);
        $this->assertFalse($book->featured);
        $this->assertSame(1, $book->revision);
    }

    public function test_member_list_shows_only_own_submissions(): void
    {
        $member = $this->memberUser();
        $other = $this->memberUser();

        $this->submit($member, ['title' => 'My Own Submission']);
        $this->submit($other, ['title' => 'Someone Elses Submission']);

        $this->actingAs($member)
            ->get('/account/submissions')
            ->assertOk()
            ->assertSee('My Own Submission')
            ->assertDontSee('Someone Elses Submission');
    }

    public function test_guest_cannot_access_submission_routes(): void
    {
        $book = $this->submit($this->memberUser(), ['title' => 'Private Submission']);

        $this->post('/logout')->assertRedirect(route('home'));

        $this->get('/account/submissions')->assertRedirect(route('login'));
        $this->get('/account/submissions/create')->assertRedirect(route('login'));
        $this->post('/account/submissions', ['title' => 'Nope'])->assertRedirect(route('login'));
        $this->get('/account/submissions/'.$book->id.'/edit')->assertRedirect(route('login'));
        $this->put('/account/submissions/'.$book->id, ['title' => 'Nope'])->assertRedirect(route('login'));
        $this->delete('/account/submissions/'.$book->id)->assertRedirect(route('login'));

        $this->assertSame('Private Submission', $book->fresh()->title);
    }

    public function test_account_page_links_to_submissions_and_favorites(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->get('/account')
            ->assertOk()
            ->assertSee('My submissions')
            ->assertSee('href="'.route('account.submissions.index').'"', false)
            ->assertSee('Favorites')
            ->assertSee('href="'.route('account.favorites.index').'"', false);
    }

    public function test_member_can_view_create_and_edit_forms_for_own_submission(): void
    {
        $member = $this->memberUser();

        $this->actingAs($member)
            ->get('/account/submissions/create')
            ->assertOk()
            ->assertSee('New submission');

        $book = $this->submit($member, ['title' => 'Editable Form']);

        $this->actingAs($member)
            ->get('/account/submissions/'.$book->id.'/edit')
            ->assertOk()
            ->assertSee('Editable Form')
            ->assertSee('Upload file');
    }

    public function test_removed_submission_cannot_be_edited_by_its_member(): void
    {
        $member = $this->memberUser();
        $book = $this->submit($member, ['title' => 'Removed Submission']);

        $this->actingAs($member)->delete('/account/submissions/'.$book->id)->assertRedirect();

        $this->actingAs($member)->get('/account/submissions/'.$book->id.'/edit')->assertForbidden();
        $this->actingAs($member)->put('/account/submissions/'.$book->id, [
            'title' => 'Changed Removed Submission',
        ])->assertForbidden();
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

    private function approve(User $admin, Book $book): void
    {
        $this->actingAs($admin)
            ->post('/admin/submissions/'.$book->id.'/approve', ['revision' => $book->revision])
            ->assertRedirect(route('admin.submissions.index'));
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
