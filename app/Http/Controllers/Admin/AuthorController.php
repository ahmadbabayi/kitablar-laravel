<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Person;
use App\Services\Admin\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages the shared people records behind book authors and translators.
 * Roles live on the book_person pivot, not on Person, so this screen lists
 * every person (including people not yet assigned to a book) and deletion is
 * blocked while any book_person link exists.
 */
class AuthorController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';

        $assignment = $request->query('assignment');
        $assignment = in_array($assignment, ['assigned', 'unassigned'], true) ? $assignment : null;

        $query = Person::query()
            ->select('people.*')
            ->selectSub($this->bookCountSubquery(), 'books_count')
            ->selectSub($this->linkCountSubquery(), 'links_count');

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $pattern = '%'.$escaped.'%';

            $query->whereRaw("people.name LIKE ? ESCAPE '!'", [$pattern]);
        }

        if ($assignment === 'unassigned') {
            $query->whereNotExists($this->anyLinkExists());
        } elseif ($assignment === 'assigned') {
            $query->whereExists($this->anyLinkExists());
        }

        $authors = $query
            ->orderBy('people.name')
            ->orderBy('people.id')
            ->paginate(25)
            ->appends($request->query());

        return view('admin.authors.index', [
            'authors' => $authors,
            'search' => $search,
            'assignment' => $assignment,
        ]);
    }

    public function create(): View
    {
        return view('admin.authors.create', ['author' => new Person]);
    }

    public function books(Person $author): View
    {
        // Restrict to books where this exact person is linked on book_person
        // with role = 'author'. The authors() relation already applies the
        // role pivot, so translator-only or other-role links never appear. The
        // search is by Person ID (not name), keeping same-named people apart.
        // Trashed books are included so the list reflects every author link.
        $books = Book::query()
            ->withTrashed()
            ->with('language')
            ->whereHas('authors', fn (EloquentBuilder $people) => $people->where('people.id', $author->id))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('admin.authors.books', [
            'author' => $author,
            'books' => $books,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $author = Person::query()->create($this->validated($request));

        $this->audit->record('author.created', $author, ['name' => $author->name]);

        return redirect()
            ->route('admin.authors.index')
            ->with('status', 'Author created. Assign this person to a book from the book edit form.');
    }

    public function edit(Person $author): View
    {
        return view('admin.authors.edit', [
            'author' => $author,
            'bookCount' => $author->linkedBookCount(),
            'linkCount' => $author->linkCount(),
        ]);
    }

    public function update(Request $request, Person $author): RedirectResponse
    {
        $data = $this->validated($request);
        $oldName = $author->name;

        $author->update($data);

        if ($oldName !== $author->name) {
            $this->audit->record('author.updated', $author, [
                'from' => $oldName,
                'to' => $author->name,
            ]);
        }

        return redirect()
            ->route('admin.authors.edit', $author->id)
            ->with('status', 'Author updated. The new name is shown everywhere this person is used.');
    }

    public function confirmDelete(Person $author): View
    {
        return view('admin.authors.delete', [
            'author' => $author,
            'bookCount' => $author->linkedBookCount(),
            'linkCount' => $author->linkCount(),
        ]);
    }

    public function destroy(Person $author): RedirectResponse
    {
        DB::transaction(function () use ($author): void {
            // The UI hides the action for a linked person, but every direct
            // DELETE request is re-checked here. The check and the delete share
            // one transaction so an attachment that commits in between cannot
            // be silently cascade-deleted: the conditional delete below deletes
            // nothing if a link exists by the time it runs.
            $this->assertUnlinked($author);

            $deleted = DB::table('people')
                ->where('id', $author->id)
                ->whereNotExists($this->anyLinkExists())
                ->delete();

            if ($deleted === 0) {
                throw $this->linkedError();
            }
        });

        $this->audit->record('author.deleted', $author, ['name' => $author->name]);

        return redirect()
            ->route('admin.authors.index')
            ->with('status', 'Author deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $data['name'] = trim($data['name']);

        if ($data['name'] === '') {
            throw ValidationException::withMessages(['name' => 'Enter an author name.']);
        }

        return $data;
    }

    /**
     * Refuse to delete a person who still has book_person rows in any role.
     * lockForUpdate() takes a row lock on engines that support it; the
     * conditional delete in destroy() is the final guard on the rest.
     */
    private function assertUnlinked(Person $author): void
    {
        $links = DB::table('book_person')
            ->where('person_id', $author->id)
            ->lockForUpdate()
            ->count();

        if ($links > 0) {
            throw $this->linkedError();
        }
    }

    private function linkedError(): ValidationException
    {
        return ValidationException::withMessages([
            'author' => 'This person is linked to one or more books and cannot be deleted. Remove every author and translator assignment first.',
        ]);
    }

    private function anyLinkExists(): \Closure
    {
        return function ($query): void {
            $query->selectRaw('1')
                ->from('book_person')
                ->whereColumn('book_person.person_id', 'people.id');
        };
    }

    private function bookCountSubquery(): Builder
    {
        return DB::table('book_person')
            ->selectRaw('count(distinct book_id)')
            ->whereColumn('book_person.person_id', 'people.id');
    }

    private function linkCountSubquery(): Builder
    {
        return DB::table('book_person')
            ->selectRaw('count(*)')
            ->whereColumn('book_person.person_id', 'people.id');
    }
}
