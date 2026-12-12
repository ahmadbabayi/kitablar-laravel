@extends('admin.layout')

@section('title', 'Delete file — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Delete file</h1>
    <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">{{ $book->title }} · {{ ucfirst($kind) }}</p>

    <div class="mt-6 rounded-xl border border-red-300 bg-red-50 p-5 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
        <p class="font-medium">This removes the database record and its private bytes.</p>
        <p class="mt-1">If another record still references the same stored path, the shared bytes are kept.</p>
        @if ($kind === 'thumbnail')
            <p class="mt-2">Only the thumbnail is removed; the cover or gallery image remains.</p>
        @elseif ($kind === 'cover' || $kind === 'gallery')
            <p class="mt-2">The image and any thumbnail belonging to it are removed.</p>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.files.destroy', [$kind, $record->id]) }}" class="mt-6 flex flex-wrap gap-3" data-confirm="Delete this file?">
        @csrf
        @method('DELETE')
        <button type="submit" class="inline-flex items-center rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Delete file</button>
        <a href="{{ route('admin.files.show', [$kind, $record->id]) }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
    </form>
@endsection
