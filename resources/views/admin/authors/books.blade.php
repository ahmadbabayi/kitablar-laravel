@extends('admin.layout')

@section('title', 'Books by '.$author->name.' — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">{{ $author->name }}</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">
                Books this person is linked to as an author. Translator-only links are not shown here.
            </p>
        </div>
        <a href="{{ route('admin.authors.index') }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Back to Authors</a>
    </div>

    <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
            <thead class="bg-stone-50 text-left dark:bg-stone-950">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Title</th>
                    <th scope="col" class="px-4 py-3 font-medium">Language</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                @forelse ($books as $book)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.books.show', $book->id) }}" class="font-medium hover:underline">{{ $book->title }}</a>
                            <p class="break-all text-stone-500 dark:text-stone-400">{{ $book->slug }}</p>
                        </td>
                        <td class="px-4 py-3">{{ $book->language?->label ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($book->trashed())
                                <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950 dark:text-red-200">Deleted</span>
                            @else
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $book->status === 'published' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-stone-200 text-stone-800 dark:bg-stone-800 dark:text-stone-200' }}">{{ ucfirst($book->status) }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">
                            This author is not linked to any books yet. Assign this person as an author from a book's edit form.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $books->links() }}</div>
@endsection
