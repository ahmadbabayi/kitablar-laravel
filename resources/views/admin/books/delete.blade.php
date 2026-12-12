@extends('admin.layout')

@section('title', 'Delete '.$book->title.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Delete book</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $book->title }}</p>

    <div class="mt-6 rounded-xl border border-red-300 bg-red-50 p-5 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
        <p class="font-medium">This deletion is recoverable.</p>
        <p class="mt-1">The book is hidden from the catalogue, homepage, OPDS feed, reader and downloads. Attached assets are kept.</p>

        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
            <div>
                <dt class="font-medium">Book files</dt>
                <dd>{{ $book->files_count }} {{ \Illuminate\Support\Str::plural('file', $book->files_count) }} will remain in private storage.</dd>
            </div>
            <div>
                <dt class="font-medium">Covers and images</dt>
                <dd>{{ $book->images_count }} {{ \Illuminate\Support\Str::plural('image', $book->images_count) }} will remain in private storage.</dd>
            </div>
        </dl>
    </div>

    <form method="POST" action="{{ route('admin.books.destroy', $book->id) }}" class="mt-6 flex flex-wrap gap-3" data-confirm="Delete this book? You can restore it later.">
        @csrf
        @method('DELETE')
        <button type="submit" class="inline-flex items-center rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Delete book</button>
        <a href="{{ route('admin.books.show', $book->id) }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
    </form>
@endsection
