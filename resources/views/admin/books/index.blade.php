@extends('admin.layout')

@section('title', 'Books — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Books</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">Search, publish, feature, delete and restore catalogue records.</p>
        </div>
        <a href="{{ route('admin.books.create') }}" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">New book</a>
    </div>

    <form method="GET" action="{{ route('admin.books.index') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900">
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <div class="min-w-0 sm:col-span-2 xl:col-span-1">
                <label for="book-search" class="block text-sm font-medium">Search</label>
                <input id="book-search" name="q" type="search" value="{{ $search }}" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            </div>
            <div class="min-w-0">
                <label for="book-author" class="block text-sm font-medium">Author</label>
                <input id="book-author" name="author" type="search" value="{{ $author }}" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            </div>
            <div>
                <label for="book-language" class="block text-sm font-medium">Language</label>
                <select id="book-language" name="language" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    <option value="" @selected($selectedLanguage === null)>All languages</option>
                    @foreach ($languages as $language)
                        <option value="{{ $language->id }}" @selected($selectedLanguage?->id === $language->id)>{{ $language->label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="book-format" class="block text-sm font-medium">Format</label>
                <select id="book-format" name="format" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    <option value="" @selected($selectedFormat === null)>All formats</option>
                    @foreach ($formats as $formatOption)
                        <option value="{{ $formatOption }}" @selected($selectedFormat === $formatOption)>{{ strtoupper($formatOption) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="book-status" class="block text-sm font-medium">Status</label>
                <select id="book-status" name="status" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    <option value="" @selected($status === null)>All active</option>
                    <option value="published" @selected($status === 'published')>Published</option>
                    <option value="draft" @selected($status === 'draft')>Draft</option>
                    <option value="deleted" @selected($status === 'deleted')>Deleted</option>
                </select>
            </div>
            <div class="flex items-end pb-2">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="featured" value="1" @checked($featured) class="rounded border-stone-300">
                    Featured only
                </label>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Filter</button>
            @if ($filtersActive)
                <a href="{{ route('admin.books.index') }}" class="text-sm font-medium text-stone-600 hover:underline dark:text-stone-400">Clear filters</a>
            @endif
        </div>
    </form>

    <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
            <thead class="bg-stone-50 text-left dark:bg-stone-950">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Title</th>
                    <th scope="col" class="px-4 py-3 font-medium">Slug</th>
                    <th scope="col" class="px-4 py-3 font-medium">Language</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    <th scope="col" class="px-4 py-3 font-medium">Featured</th>
                    <th scope="col" class="px-4 py-3 font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                @forelse ($books as $book)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.books.show', $book->id) }}" class="font-medium hover:underline">{{ $book->title }}</a>
                            @if ($book->authors->isNotEmpty())
                                <p class="text-stone-500 dark:text-stone-400">{{ $book->authors->pluck('name')->join(', ') }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 break-all">{{ $book->slug }}</td>
                        <td class="px-4 py-3">{{ $book->language?->label ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($book->trashed())
                                <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950 dark:text-red-200">Deleted</span>
                            @else
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $book->status === 'published' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-stone-200 text-stone-800 dark:bg-stone-800 dark:text-stone-200' }}">{{ ucfirst($book->status) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $book->featured ? 'Yes' : 'No' }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($book->trashed())
                                    <form method="POST" action="{{ route('admin.books.restore', $book->id) }}">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Restore</button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.books.edit', $book->id) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit</a>
                                    <form method="POST" action="{{ route($book->status === 'published' ? 'admin.books.unpublish' : 'admin.books.publish', $book->id) }}">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $book->status === 'published' ? 'Unpublish' : 'Publish' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route($book->featured ? 'admin.books.unfeature' : 'admin.books.feature', $book->id) }}">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $book->featured ? 'Unfeature' : 'Feature' }}</button>
                                    </form>
                                    <a href="{{ route('admin.books.delete', $book->id) }}" class="rounded-md border border-red-300 px-2 py-1 text-xs text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">No books matched these filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $books->links() }}</div>
@endsection
