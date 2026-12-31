@extends('admin.layout')

@section('title', 'Authors — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Authors</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">
                People who can be assigned to books as authors or translators. Names are shared records: renaming one updates it everywhere it is used.
            </p>
        </div>
        <a href="{{ route('admin.authors.create') }}" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">New author</a>
    </div>

    <form method="GET" action="{{ route('admin.authors.index') }}" class="mt-6 flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-4 sm:flex-row sm:items-end dark:border-stone-800 dark:bg-stone-900">
        <div class="min-w-0 flex-1">
            <label for="author-search" class="block text-sm font-medium">Search</label>
            <input id="author-search" name="q" type="search" value="{{ $search }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        </div>
        <div>
            <label for="author-assignment" class="block text-sm font-medium">Assignment</label>
            <select id="author-assignment" name="assignment" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                <option value="" @selected($assignment === null)>All people</option>
                <option value="unassigned" @selected($assignment === 'unassigned')>No books yet</option>
                <option value="assigned" @selected($assignment === 'assigned')>Linked to a book</option>
            </select>
        </div>
        <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Filter</button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
            <thead class="bg-stone-50 text-left dark:bg-stone-950">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Name</th>
                    <th scope="col" class="px-4 py-3 font-medium">Books</th>
                    <th scope="col" class="px-4 py-3 font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                @forelse ($authors as $author)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.authors.edit', $author->id) }}" class="font-medium hover:underline">{{ $author->name }}</a>
                        </td>
                        <td class="px-4 py-3">
                            @if ($author->links_count > 0)
                                {{ $author->books_count }} {{ \Illuminate\Support\Str::plural('book', $author->books_count) }}
                            @else
                                <span class="rounded-full bg-stone-200 px-2 py-0.5 text-xs font-medium text-stone-800 dark:bg-stone-800 dark:text-stone-200">No books yet</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('admin.authors.books', $author->id) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">View books</a>
                                <a href="{{ route('admin.authors.edit', $author->id) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit</a>
                                <a href="{{ route('admin.authors.delete', $author->id) }}" class="rounded-md border border-red-300 px-2 py-1 text-xs text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">No authors matched these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $authors->links() }}</div>
@endsection
