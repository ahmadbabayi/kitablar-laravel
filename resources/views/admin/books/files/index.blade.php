@extends('admin.layout')

@section('title', 'Files — '.$book->title.' — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Files</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $book->title }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.books.show', $book->id) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Back to book</a>
            <a href="{{ route('admin.books.files.create', $book->id) }}" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Add file</a>
        </div>
    </div>

    @if ($book->trashed())
        <div class="mt-6 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
            This book is deleted. Its files remain available to administrators but are not visible on public surfaces.
        </div>
    @endif

    <section class="mt-8" aria-labelledby="book-files-heading">
        <h2 id="book-files-heading" class="text-xl font-semibold">Book files</h2>
        @if ($book->files->isEmpty())
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">No book files.</p>
        @else
            <ul role="list" class="mt-3 divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                @foreach ($book->files as $file)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <span class="min-w-0 break-words">{{ $file->original_name }} <span class="text-stone-500 dark:text-stone-400">({{ strtoupper($file->format) }})</span></span>
                        <a href="{{ route('admin.files.show', ['file', $file->id]) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Manage file</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
