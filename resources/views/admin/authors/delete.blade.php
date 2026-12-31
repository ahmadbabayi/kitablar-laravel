@extends('admin.layout')

@section('title', 'Delete '.$author->name.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Delete author</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $author->name }}</p>

    @if ($linkCount > 0)
        <div class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <p class="font-medium">This person cannot be deleted.</p>
            <p class="mt-1">
                They are linked to {{ $bookCount }} {{ \Illuminate\Support\Str::plural('book', $bookCount) }}
                ({{ $linkCount }} {{ \Illuminate\Support\Str::plural('assignment', $linkCount) }}), counting every role and every book, including unpublished drafts.
            </p>
            <p class="mt-2">
                Deleting is only allowed once no book links remain. Remove this person from the authors and translators of every book first; existing links are never detached automatically.
            </p>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('admin.authors.edit', $author->id) }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Back to author</a>
            <a href="{{ route('admin.authors.index') }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">All authors</a>
        </div>
    @else
        <div class="mt-6 rounded-xl border border-red-300 bg-red-50 p-5 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
            <p class="font-medium">This deletion cannot be undone.</p>
            <p class="mt-1">This person is not linked to any book, so no assignments will be affected. If they are assigned to a book later, that assignment is never removed automatically.</p>
            <p class="mt-2">For safety the server re-checks that no book links exist at the moment of deletion.</p>
        </div>

        <form method="POST" action="{{ route('admin.authors.destroy', $author->id) }}" class="mt-6 flex flex-wrap gap-3" data-confirm="Delete this author? This cannot be undone.">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex items-center rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Delete author</button>
            <a href="{{ route('admin.authors.edit', $author->id) }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
        </form>
    @endif
@endsection
