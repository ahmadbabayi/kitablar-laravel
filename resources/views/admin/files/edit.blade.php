@extends('admin.layout')

@section('title', 'Edit file metadata — Kitablar administration')

@section('content')
    @php($isFile = $record instanceof \App\Models\BookFile)

    <h1 class="text-3xl font-bold tracking-tight">Edit file metadata</h1>
    <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">{{ $book->title }} · {{ ucfirst($kind) }}</p>

    <form method="POST" action="{{ route('admin.files.update', [$kind, $record->id]) }}" class="mt-6 max-w-xl rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @csrf
        @method('PUT')

        @if ($isFile)
            <label for="original_name" class="block text-sm font-medium">Display name</label>
            <input id="original_name" name="original_name" type="text" required maxlength="255" value="{{ old('original_name', $record->original_name) }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            @error('original_name')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
        @else
            <label for="alt_text" class="block text-sm font-medium">Alt text</label>
            <input id="alt_text" name="alt_text" type="text" maxlength="255" value="{{ old('alt_text', $record->alt_text) }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            @error('alt_text')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Save metadata</button>
            <a href="{{ route('admin.files.show', [$kind, $record->id]) }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
        </div>
    </form>
@endsection
