@extends('admin.layout')

@section('title', 'File details — Kitablar administration')

@section('content')
    @php($isFile = $record instanceof \App\Models\BookFile)

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">{{ $isFile ? $record->original_name : ucfirst($kind).' #'.$record->id }}</h1>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">{{ $book->title }} · {{ ucfirst($kind) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.files.edit', [$kind, $record->id]) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit metadata</a>
            <a href="{{ route('admin.files.preview', [$kind, $record->id]) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $isFile ? 'Preview / download' : 'Preview image' }}</a>
            <a href="{{ route('admin.files.delete', [$kind, $record->id]) }}" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
        </div>
    </div>

    <dl class="mt-6 grid gap-4 rounded-xl border border-stone-200 bg-white p-5 sm:grid-cols-2 dark:border-stone-800 dark:bg-stone-900">
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Book</dt><dd class="mt-1"><a href="{{ route('admin.books.show', $book->id) }}" class="hover:underline">{{ $book->title }}</a></dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Type</dt><dd class="mt-1">{{ ucfirst($kind) }}</dd></div>
        @if ($isFile)
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Format</dt><dd class="mt-1">{{ strtoupper($record->format) }}</dd></div>
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Size</dt><dd class="mt-1">{{ $record->size !== null ? number_format($record->size).' bytes' : 'Unknown' }}</dd></div>
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Stored MIME type</dt><dd class="mt-1">{{ $record->mime_type ?? 'Unknown' }}</dd></div>
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Display name</dt><dd class="mt-1 break-words">{{ $record->original_name }}</dd></div>
        @else
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Role</dt><dd class="mt-1">{{ ucfirst($record->role) }}</dd></div>
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Alt text</dt><dd class="mt-1">{{ $record->alt_text ?? '—' }}</dd></div>
            <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Thumbnail</dt><dd class="mt-1">{{ $record->thumbnail_path ? 'Present' : 'Not set' }}</dd></div>
        @endif
        <div class="sm:col-span-2"><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Storage</dt><dd class="mt-1">Private local disk; served only through authorized administration routes.</dd></div>
    </dl>

    @if (! $isFile)
        <div class="mt-6 max-w-sm overflow-hidden rounded-lg border border-stone-200 dark:border-stone-800">
            <img src="{{ route('admin.files.preview', [$kind, $record->id]) }}" alt="{{ $record->alt_text ?? 'Image preview' }}" class="h-auto w-full">
        </div>
    @endif

    <section class="mt-8" aria-labelledby="replace-heading">
        <h2 id="replace-heading" class="text-xl font-semibold">Replace file</h2>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            The new file is validated and stored first. The record is switched only after a successful save; the previous bytes are removed only when no other record references them.
        </p>
        <form method="POST" action="{{ route('admin.files.replace', [$kind, $record->id]) }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
            @csrf
            <div class="min-w-0 flex-1">
                <label for="replace-upload" class="block text-sm font-medium">Replacement file</label>
                <input id="replace-upload" name="upload" type="file" required class="mt-1 block w-full text-sm">
                @error('upload')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800" data-confirm="Replace this file?">Replace</button>
        </form>
    </section>
@endsection
