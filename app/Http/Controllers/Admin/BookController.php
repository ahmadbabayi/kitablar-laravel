<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFile;
use App\Models\Language;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\BookAuthorService;
use App\Services\Admin\ManagedFileService;
use App\Services\Telegram\TelegramBookSender;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BookController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly BookAuthorService $bookAuthors,
        private readonly ManagedFileService $files,
        private readonly TelegramBookSender $telegram,
    ) {
    }

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = is_string($status) ? $status : null;

        $query = in_array($status, ['published', 'draft', 'deleted'], true) && $status === 'deleted'
            ? Book::onlyTrashed()
            : Book::query();

        if ($status === 'published' || $status === 'draft') {
            $query->where('status', $status);
        }

        if ($request->query('featured') === '1') {
            $query->where('featured', true);
        }

        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $pattern = '%'.$escaped.'%';

            $query->where(function ($builder) use ($pattern): void {
                $builder->whereRaw("books.title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("books.slug LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("books.isbn LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $languages = $this->languages();

        $rawLanguage = $request->query('language');
        $selectedLanguage = null;

        if (is_string($rawLanguage) && ctype_digit($rawLanguage)) {
            $selectedLanguage = $languages->firstWhere('id', (int) $rawLanguage);
        }

        if ($selectedLanguage !== null) {
            $query->where('language_id', $selectedLanguage->id);
        }

        $author = $request->query('author');
        $author = is_string($author) ? trim($author) : '';

        if ($author !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $author);
            $pattern = '%'.$escaped.'%';

            // Only the book's author relationship counts here; translators and
            // other contributors must not satisfy an author-name search.
            $query->whereHas('authors', function ($people) use ($pattern): void {
                $people->whereRaw("people.name LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $formats = BookFile::query()
            ->select('format')
            ->whereNotNull('format')
            ->distinct()
            ->orderBy('format')
            ->pluck('format')
            ->map(fn (mixed $format): string => strtolower((string) $format))
            ->filter(fn (string $format): bool => $format !== '')
            ->unique()
            ->sort()
            ->values();

        $rawFormat = $request->query('format');
        $selectedFormat = null;

        if (is_string($rawFormat)) {
            $candidate = strtolower(trim($rawFormat));

            if ($candidate !== '' && $formats->contains($candidate)) {
                $selectedFormat = $candidate;
            }
        }

        if ($selectedFormat !== null) {
            // The existence check keeps a book that has more than one matching
            // file to a single row.
            $query->withDownloadableFormat($selectedFormat);
        }

        $filtersActive = $search !== ''
            || $status !== null
            || $request->query('featured') === '1'
            || $selectedLanguage !== null
            || $author !== ''
            || $selectedFormat !== null;

        $books = $query
            ->with(['language', 'authors'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->appends($request->query());

        return view('admin.books.index', [
            'books' => $books,
            'search' => $search,
            'author' => $author,
            'status' => $status,
            'featured' => $request->query('featured') === '1',
            'languages' => $languages,
            'selectedLanguage' => $selectedLanguage,
            'formats' => $formats,
            'selectedFormat' => $selectedFormat,
            'filtersActive' => $filtersActive,
        ]);
    }

    public function create(): View
    {
        return view('admin.books.create', [
            'book' => new Book(['status' => 'draft', 'allow_comments' => false]),
            'languages' => $this->languages(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['created_by_user_id'] = $request->user()->id;
        $data['featured'] = false;
        $data['is_member_submission'] = false;
        $data['review_status'] = Book::REVIEW_NONE;

        $book = Book::query()->create($data);

        $this->audit->record('book.created', $book, ['status' => $book->status]);

        return redirect()
            ->route('admin.books.show', $book->id)
            ->with('status', 'Book created.');
    }

    public function show(int $book): View
    {
        $record = Book::withTrashed()
            ->with(['language', 'authors', 'translators', 'tags', 'files', 'images', 'cover', 'creator', 'reviewer'])
            ->findOrFail($book);

        return view('admin.books.show', [
            'book' => $record,
            'telegramChannel' => $this->telegram->destination(),
        ]);
    }

    public function files(int $book): View
    {
        $record = Book::withTrashed()->findOrFail($book);
        $record->load('files');

        return view('admin.books.files.index', ['book' => $record]);
    }

    public function createFile(int $book): View
    {
        $record = Book::withTrashed()->findOrFail($book);

        return view('admin.books.files.create', ['book' => $record]);
    }

    public function storeFile(Request $request, int $book): RedirectResponse
    {
        $record = Book::withTrashed()->findOrFail($book);

        $data = $request->validate([
            'upload' => ['required', 'file'],
            'original_name' => ['nullable', 'string', 'max:255'],
        ]);

        $file = $this->files->storeBookFile($record, $request->file('upload'), $data['original_name'] ?? null);
        $this->audit->record('file.uploaded', $file, ['kind' => 'file', 'format' => $file->format]);

        return redirect()
            ->route('admin.books.files.index', $record->id)
            ->with('status', 'Book file uploaded.');
    }

    public function createImage(int $book): View
    {
        $record = Book::withTrashed()->findOrFail($book);

        return view('admin.books.images.create', ['book' => $record]);
    }

    /**
     * Store a supplementary image for the routed book. The role is forced to
     * "gallery", so this can never create or replace the cover even when the
     * book has no cover yet.
     */
    public function storeImage(Request $request, int $book): RedirectResponse
    {
        $record = Book::withTrashed()->findOrFail($book);

        $data = $request->validate([
            'upload' => ['required', 'file'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);

        $image = $this->files->storeImage($record, $request->file('upload'), 'gallery', $data['alt_text'] ?? null);
        $this->audit->record('file.uploaded', $image, ['kind' => $image->role]);

        return redirect()
            ->route('admin.books.show', $record->id)
            ->with('status', 'Supplementary image uploaded.');
    }

    public function edit(Request $request, Book $book): View
    {
        // A previously submitted value wins, so a failed save keeps the text
        // the admin typed instead of resetting it to the stored authors. A
        // blank value is also preserved: an empty string clears the field on
        // purpose, so it must not snap back to the stored names.
        $oldInput = $request->session()->getOldInput();
        $hasOldAuthors = is_array($oldInput) && array_key_exists('authors', $oldInput);
        $oldAuthors = $hasOldAuthors ? $oldInput['authors'] : null;

        $authorsText = $hasOldAuthors
            ? (is_string($oldAuthors) ? $oldAuthors : '')
            : $this->bookAuthors->prefilled($book);

        return view('admin.books.edit', [
            'book' => $book,
            'languages' => $this->languages(),
            'authorField' => $authorsText,
            'authorAmbiguity' => $this->bookAuthors->ambiguities($book, $authorsText),
        ]);
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $data = $this->validated($request, $book);

        // A request without the Authors field leaves the current assignments
        // alone. A present but blank field is an explicit clear, and it only
        // removes this book's links; people records are never deleted. The
        // middleware turns an empty field into null, which is still a clear.
        $authorPlan = null;

        if ($request->has('authors')) {
            $rawAuthors = $request->input('authors');

            if ($rawAuthors === null) {
                $rawAuthors = '';
            } elseif (! is_string($rawAuthors)) {
                return back()
                    ->withErrors(['authors' => 'The Authors field must be plain text.'])
                    ->withInput();
            }

            $rawChoices = $request->input('author_choice');
            $choices = is_array($rawChoices) ? $rawChoices : [];

            $plan = $this->bookAuthors->plan($book, $rawAuthors, $choices);

            if ($plan['error'] !== null) {
                return back()
                    ->withErrors(['authors' => $plan['error']])
                    ->withInput();
            }

            $authorPlan = $plan['items'];
        }

        $oldStatus = $book->status;
        $blockedPublication = false;
        $authorsChanged = false;

        // The book fields, any new person records and the author assignments
        // are committed together, so a rejected request leaves nothing behind.
        DB::transaction(function () use ($book, $data, $authorPlan, &$blockedPublication, &$authorsChanged): void {
            if ($book->isMemberSubmission() && $data['status'] === 'published') {
                // Do not trust the route-bound model's review state. A member
                // edit may have moved the submission back to pending after this
                // request resolved the model, so guard publication in the
                // UPDATE itself.
                $updated = Book::query()
                    ->whereKey($book->id)
                    ->where('is_member_submission', true)
                    ->where('review_status', Book::REVIEW_APPROVED)
                    ->whereNull('removed_at')
                    ->update(array_merge($data, ['updated_at' => now()]));

                if ($updated === 0) {
                    $blockedPublication = true;

                    return;
                }

                $book->refresh();
            } else {
                $book->update($data);
            }

            if ($authorPlan !== null) {
                $authorsChanged = $this->bookAuthors->apply($book, $authorPlan);
            }
        });

        if ($blockedPublication) {
            return back()
                ->withErrors(['status' => 'Approve this member submission from the review queue before publishing it.'])
                ->withInput();
        }

        if ($authorsChanged) {
            $this->audit->record('book.authors_updated', $book, ['count' => $book->authors()->count()]);
        }

        $this->audit->record('book.updated', $book, ['status' => $book->status]);

        if ($oldStatus !== $book->status) {
            $this->audit->record(
                $book->status === 'published' ? 'book.published' : 'book.unpublished',
                $book
            );
        }

        return redirect()
            ->route('admin.books.show', $book->id)
            ->with('status', 'Book updated.');
    }

    public function confirmDelete(Book $book): View
    {
        $book->loadCount(['files', 'images']);

        return view('admin.books.delete', ['book' => $book]);
    }

    public function destroy(Book $book): RedirectResponse
    {
        $book->delete();

        $this->audit->record('book.deleted', $book, [
            'files' => $book->files()->count(),
            'images' => $book->images()->count(),
        ]);

        return redirect()
            ->route('admin.books.index')
            ->with('status', 'Book moved to the recoverable deleted list. Attached files and images were not purged.');
    }

    public function restore(int $book): RedirectResponse
    {
        $record = Book::onlyTrashed()->findOrFail($book);
        $record->restore();

        // A member submission is never restored straight to public view. It
        // returns to draft and must be reviewed again.
        if ($record->isMemberSubmission()) {
            $record->update([
                'status' => 'draft',
                'review_status' => Book::REVIEW_PENDING,
                'removed_at' => null,
                'submitted_at' => now(),
                'reviewed_at' => null,
                'reviewed_by_user_id' => null,
                'moderation_note' => null,
                'revision' => $record->revision + 1,
            ]);
        }

        $this->audit->record('book.restored', $record);

        return redirect()
            ->route('admin.books.show', $record->id)
            ->with('status', 'Book restored.');
    }

    public function publish(Book $book): RedirectResponse
    {
        if ($book->isMemberSubmission()) {
            // The route-bound model may be stale. Re-check approval and removal
            // in the same UPDATE that publishes the book.
            $updated = Book::query()
                ->whereKey($book->id)
                ->where('is_member_submission', true)
                ->where('review_status', Book::REVIEW_APPROVED)
                ->whereNull('removed_at')
                ->update(['status' => 'published', 'updated_at' => now()]);

            if ($updated === 0) {
                return back()->withErrors([
                    'book' => 'Member submissions must be approved from the review queue before publishing.',
                ]);
            }

            $book->refresh();
        } else {
            $book->update(['status' => 'published']);
        }

        $this->audit->record('book.published', $book);

        return back()->with('status', 'Book published.');
    }

    public function unpublish(Book $book): RedirectResponse
    {
        $book->update(['status' => 'draft']);
        $this->audit->record('book.unpublished', $book);

        return back()->with('status', 'Book unpublished.');
    }

    public function feature(Book $book): RedirectResponse
    {
        $book->update(['featured' => true]);
        $this->audit->record('book.featured', $book);

        return back()->with('status', 'Book featured.');
    }

    public function unfeature(Book $book): RedirectResponse
    {
        $book->update(['featured' => false]);
        $this->audit->record('book.unfeatured', $book);

        return back()->with('status', 'Book removed from featured selections.');
    }

    /**
     * Manually publish one published book to the configured Telegram channel.
     * This never runs automatically: it is triggered only by this admin POST,
     * and it refuses a book that is not published.
     */
    public function sendToTelegram(Book $book): RedirectResponse
    {
        if (! $book->isPublished()) {
            return back()->withErrors([
                'telegram' => 'Only a published book can be sent to Telegram.',
            ]);
        }

        // One send per book at a time. The lock is released in every path so a
        // failure never leaves the book stuck.
        $lock = Cache::lock(TelegramBookSender::lockKey($book->id), 300);

        if (! $lock->get()) {
            return back()->withErrors([
                'telegram' => 'A Telegram send for this book is already in progress. Wait for it to finish, then check the channel before trying again.',
            ]);
        }

        try {
            $book->load(['authors', 'cover', 'files']);
            $result = $this->telegram->send($book);
        } finally {
            $lock->release();
        }

        $channel = $this->telegram->destination();

        if ($result->isSent()) {
            $this->audit->record('book.telegram_sent', $book, [
                'steps' => count($result->succeeded()),
            ]);

            return back()->with('status', $result->summary($book->title, $channel));
        }

        $this->audit->record('book.telegram_send_failed', $book, [
            'failed_step' => $result->failedStep() ?? 'preflight',
        ]);

        return back()->withErrors(['telegram' => $result->summary($book->title, $channel)]);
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
            'status' => ['required', Rule::in(['draft', 'published'])],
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
