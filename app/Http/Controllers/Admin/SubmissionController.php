<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Services\Admin\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubmissionController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $pending = Book::query()
            ->memberSubmissions()
            ->whereNull('removed_at')
            ->where('review_status', Book::REVIEW_PENDING)
            ->with(['creator', 'language'])
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate(25);

        $removed = Book::query()
            ->memberSubmissions()
            ->whereNotNull('removed_at')
            ->with(['creator', 'language'])
            ->orderByDesc('removed_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.submissions.index', [
            'pending' => $pending,
            'removed' => $removed,
        ]);
    }

    public function approve(Request $request, int $book): RedirectResponse
    {
        $record = $this->memberSubmission($book);
        $data = $request->validate(['revision' => ['required', 'integer']]);
        $revision = (int) $data['revision'];

        // The revision, pending state and removal check are part of the same
        // conditional UPDATE that publishes the book. A member edit or file
        // change that commits after the review page was opened therefore
        // changes the row before this statement runs, and the statement
        // affects zero rows instead of publishing stale content.
        $approved = DB::transaction(function () use ($record, $revision, $request): bool {
            $updated = Book::query()
                ->whereKey($record->id)
                ->where('is_member_submission', true)
                ->where('revision', $revision)
                ->where('review_status', Book::REVIEW_PENDING)
                ->whereNull('removed_at')
                ->update([
                    'status' => 'published',
                    'review_status' => Book::REVIEW_APPROVED,
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => $request->user()->id,
                    'moderation_note' => null,
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                return false;
            }

            $record->refresh();
            $this->audit->record('book.submission_approved', $record, ['revision' => $record->revision]);

            return true;
        });

        if (! $approved) {
            return back()->withErrors([
                'revision' => 'This submission changed after you opened it. Review the latest version before approving.',
            ]);
        }

        return redirect()
            ->route('admin.submissions.index')
            ->with('status', 'Submission approved and published.');
    }

    public function reject(Request $request, int $book): RedirectResponse
    {
        $record = $this->memberSubmission($book);
        $data = $request->validate([
            'revision' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! $this->revisionMatches($record, (int) $data['revision'])) {
            return back()->withErrors([
                'revision' => 'This submission changed after you opened it. Review the latest version before rejecting.',
            ]);
        }

        $record->update([
            'status' => 'draft',
            'review_status' => Book::REVIEW_REJECTED,
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $request->user()->id,
            'moderation_note' => $data['note'] ?? null,
        ]);

        $this->audit->record('book.submission_rejected', $record, [
            'revision' => $record->revision,
            'has_note' => ($data['note'] ?? null) !== null,
        ]);

        return redirect()
            ->route('admin.submissions.index')
            ->with('status', 'Submission rejected. It remains hidden from public surfaces.');
    }

    public function restore(int $book): RedirectResponse
    {
        $record = Book::withTrashed()->findOrFail($book);

        abort_unless($record->is_member_submission, 404);
        abort_unless($record->isRemoved() || $record->trashed(), 404);

        if ($record->trashed()) {
            $record->restore();
        }

        $record->update([
            'removed_at' => null,
            'status' => 'draft',
            'review_status' => Book::REVIEW_PENDING,
            'submitted_at' => now(),
            'reviewed_at' => null,
            'reviewed_by_user_id' => null,
            'moderation_note' => null,
            'revision' => $record->revision + 1,
        ]);

        $this->audit->record('book.submission_restored', $record, ['revision' => $record->revision]);

        return redirect()
            ->route('admin.submissions.index')
            ->with('status', 'Submission restored to draft and returned to the review queue.');
    }

    private function memberSubmission(int $id): Book
    {
        $record = Book::query()->findOrFail($id);

        abort_unless($record->is_member_submission, 404);

        return $record;
    }

    private function revisionMatches(Book $book, int $revision): bool
    {
        return $book->revision === $revision;
    }
}
