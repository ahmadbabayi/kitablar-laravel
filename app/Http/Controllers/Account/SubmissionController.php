<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFile;
use App\Models\Language;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\ManagedFileService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SubmissionController extends Controller
{
    public function __construct(
        private readonly ManagedFileService $files,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $submissions = Book::query()
            ->where('is_member_submission', true)
            ->where('created_by_user_id', $request->user()->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('account.submissions.index', ['submissions' => $submissions]);
    }

    public function create(): View
    {
        return view('account.submissions.create', [
            'book' => new Book(['allow_comments' => false]),
            'languages' => $this->languages(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $data['created_by_user_id'] = $request->user()->id;
        $data['is_member_submission'] = true;
        $data['status'] = 'draft';
        $data['review_status'] = Book::REVIEW_PENDING;
        $data['submitted_at'] = now();
        $data['featured'] = false;
        $data['revision'] = 0;

        $book = Book::query()->create($data);

        $this->audit->record('book.submission_created', $book, ['revision' => $book->revision]);

        return redirect()
            ->route('account.submissions.index')
            ->with('status', 'Your submission was sent for review.');
    }

    public function edit(Request $request, int $book): View
    {
        $record = $this->ownSubmission($request, $book);
        $record->load(['language', 'files']);

        return view('account.submissions.edit', [
            'book' => $record,
            'languages' => $this->languages(),
        ]);
    }

    public function update(Request $request, int $book): RedirectResponse
    {
        $record = $this->ownSubmission($request, $book);
        $data = $this->validated($request, $record);

        // Any member edit must re-enter moderation and must never stay public.
        // This is one conditional UPDATE: if an approval commits between the
        // ownership check above and this write, either this write lands first
        // (bumping the revision, so the approval's revision guard fails) or the
        // approval lands first and this write hides the book again.
        $updated = Book::query()
            ->whereKey($record->id)
            ->where('is_member_submission', true)
            ->where('created_by_user_id', $request->user()->id)
            ->whereNull('removed_at')
            ->update(array_merge($data, [
                'status' => 'draft',
                'review_status' => Book::REVIEW_PENDING,
                'submitted_at' => now(),
                'reviewed_at' => null,
                'reviewed_by_user_id' => null,
                'moderation_note' => null,
                'revision' => DB::raw('revision + 1'),
                'updated_at' => now(),
            ]));

        if ($updated === 0) {
            abort(409, 'This submission is no longer available for editing.');
        }

        $record->refresh();

        $this->audit->record('book.submission_updated', $record, ['revision' => $record->revision]);

        return redirect()
            ->route('account.submissions.index')
            ->with('status', 'Your changes were saved and sent for review.');
    }

    public function remove(Request $request, int $book): RedirectResponse
    {
        $record = $this->ownSubmission($request, $book);

        $record->update([
            'removed_at' => now(),
            'status' => 'draft',
        ]);

        $this->audit->record('book.submission_removed', $record, ['revision' => $record->revision]);

        return redirect()
            ->route('account.submissions.index')
            ->with('status', 'Your submission was removed from public view. Its files were kept.');
    }

    public function uploadFile(Request $request, int $book): RedirectResponse
    {
        $record = $this->ownSubmission($request, $book);

        $data = $request->validate([
            'upload' => ['required', 'file'],
            'original_name' => ['nullable', 'string', 'max:255'],
        ]);

        // The file row and the return-to-review transition commit together, so
        // an approval can never see the new file under the old revision.
        $file = $this->files->storeBookFile(
            $record,
            $request->file('upload'),
            $data['original_name'] ?? null,
            function () use ($record): void {
                $this->returnToReview($record);
            }
        );

        $this->audit->record('file.uploaded', $file, ['kind' => 'file', 'format' => $file->format]);

        return redirect()
            ->route('account.submissions.edit', $record->id)
            ->with('status', 'File uploaded. The submission is awaiting review again.');
    }

    public function deleteFile(Request $request, int $book, int $file): RedirectResponse
    {
        $record = $this->ownSubmission($request, $book);

        $attachment = BookFile::query()
            ->where('book_id', $record->id)
            ->whereKey($file)
            ->firstOrFail();

        // The row delete and the return-to-review transition commit together.
        // The stored file is removed only after that transaction commits.
        $this->files->deleteBookFile($attachment, function () use ($record): void {
            $this->returnToReview($record);
        });

        $this->audit->record('file.deleted', $record, ['kind' => 'file']);

        return redirect()
            ->route('account.submissions.edit', $record->id)
            ->with('status', 'File removed. The submission is awaiting review again.');
    }

    /**
     * Move a submission back into review as one conditional UPDATE. The
     * revision is incremented in the database, not from a stale model value,
     * so an approval that already read the old revision cannot match. Throwing
     * here rolls back the surrounding file transaction.
     */
    private function returnToReview(Book $book): void
    {
        $updated = Book::query()
            ->whereKey($book->id)
            ->where('is_member_submission', true)
            ->whereNull('removed_at')
            ->update([
                'status' => 'draft',
                'review_status' => Book::REVIEW_PENDING,
                'submitted_at' => now(),
                'reviewed_at' => null,
                'reviewed_by_user_id' => null,
                'moderation_note' => null,
                'revision' => DB::raw('revision + 1'),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'submission' => 'This submission is no longer available for review.',
            ]);
        }

        $book->refresh();
    }

    /**
     * Resolve a submission the current member is allowed to manage. The
     * server-controlled marker and the creator id must both match, so ordinary
     * catalogue records never become member-editable.
     */
    private function ownSubmission(Request $request, int $id): Book
    {
        $book = Book::query()->findOrFail($id);

        abort_unless(
            $book->is_member_submission
                && (int) $book->created_by_user_id === (int) $request->user()->id,
            403
        );

        abort_if($book->isRemoved(), 403, 'This submission has been removed.');

        return $book;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Book $book = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'not_regex:/[\/\\\\?#\s]/u', Rule::unique('books', 'slug')->ignore($book?->id)],
            'language_id' => ['nullable', 'integer', 'exists:languages,id'],
            'isbn' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:20000'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'allow_comments' => ['sometimes', 'boolean'],
        ]);

        $data['allow_comments'] = $request->boolean('allow_comments');

        if (($data['slug'] ?? '') === '') {
            $base = Str::slug($data['title']);
            $data['slug'] = $base !== '' ? $base : 'book-'.Str::lower(Str::random(10));

            $suffix = 2;

            while (Book::withTrashed()->where('slug', $data['slug'])->exists()) {
                $data['slug'] = (($base !== '' ? $base : 'book').'-'.$suffix);
                $suffix++;
            }
        }

        return $data;
    }

    private function languages()
    {
        return Language::query()->orderBy('label')->orderBy('code')->get();
    }
}
