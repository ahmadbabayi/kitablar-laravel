@extends('admin.layout')

@section('title', 'Add image — '.$book->title.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Add image</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">
        Uploading a supplementary image to <span class="font-medium text-stone-900 dark:text-stone-100">{{ $book->title }}</span>.
        Images are validated by content and stored on the private local disk with a server-generated name.
        This adds a gallery image and never changes or creates the cover.
    </p>

    <form method="POST" action="{{ route('admin.books.images.store', $book->id) }}" enctype="multipart/form-data" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @csrf

        <div class="grid gap-5">
            <div>
                <label for="upload" class="block text-sm font-medium">Image</label>
                <input id="upload" name="upload" type="file" accept="image/*" required class="mt-1 block w-full text-sm">
                <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
                    JPG, PNG, GIF, WEBP or AVIF up to 10 MB.
                </p>
                @error('upload')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="alt_text" class="block text-sm font-medium">Alt text</label>
                <input id="alt_text" name="alt_text" type="text" maxlength="255" value="{{ old('alt_text') }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                @error('alt_text')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Upload</button>
            <a href="{{ route('admin.books.show', $book->id) }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
        </div>
    </form>
@endsection
