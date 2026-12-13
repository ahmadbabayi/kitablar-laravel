@extends('admin.layout')

@section('title', 'Add file — '.$book->title.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Add file</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">
        Uploading to <span class="font-medium text-stone-900 dark:text-stone-100">{{ $book->title }}</span>.
        Files are validated by content and stored on the private local disk with a server-generated name.
    </p>

    <form method="POST" action="{{ route('admin.books.files.store', $book->id) }}" enctype="multipart/form-data" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @csrf

        <div class="grid gap-5">
            <div>
                <label for="upload" class="block text-sm font-medium">File</label>
                <input id="upload" name="upload" type="file" required class="mt-1 block w-full text-sm">
                <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
                    PDF, EPUB, DOC, TXT or HTML up to 50 MB. Executables are rejected.
                </p>
                @error('upload')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="original_name" class="block text-sm font-medium">Display name</label>
                <input id="original_name" name="original_name" type="text" maxlength="255" value="{{ old('original_name') }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                @error('original_name')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Upload</button>
            <a href="{{ route('admin.books.files.index', $book->id) }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
        </div>
    </form>
@endsection
