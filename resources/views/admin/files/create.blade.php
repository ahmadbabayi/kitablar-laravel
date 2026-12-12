@extends('admin.layout')

@section('title', 'Upload file — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Upload file</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">
        Files are validated by content and stored on the private local disk with a server-generated name.
    </p>

    <form method="POST" action="{{ route('admin.files.store') }}" enctype="multipart/form-data" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @csrf

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="book_id" class="block text-sm font-medium">Book</label>
                <select id="book_id" name="book_id" required class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    <option value="">Choose a book</option>
                    @foreach ($books as $book)
                        <option value="{{ $book->id }}" @selected((string) old('book_id', $selectedBookId) === (string) $book->id)>{{ $book->title }}</option>
                    @endforeach
                </select>
                @error('book_id')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="kind" class="block text-sm font-medium">Type</label>
                <select id="kind" name="kind" required class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    @foreach (['file' => 'Book file', 'cover' => 'Cover', 'gallery' => 'Gallery image', 'thumbnail' => 'Thumbnail for an existing image'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('kind', $selectedKind) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('kind')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2">
                <label for="upload" class="block text-sm font-medium">File</label>
                <input id="upload" name="upload" type="file" required class="mt-1 block w-full text-sm">
                <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
                    Book files: PDF, EPUB, DOC, TXT or HTML up to 50 MB. Images: JPEG, PNG, GIF, WebP or AVIF up to 10 MB. Executables are rejected.
                </p>
                @error('upload')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="original_name" class="block text-sm font-medium">Display name (book files)</label>
                <input id="original_name" name="original_name" type="text" maxlength="255" value="{{ old('original_name') }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                @error('original_name')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="alt_text" class="block text-sm font-medium">Alt text (images)</label>
                <input id="alt_text" name="alt_text" type="text" maxlength="255" value="{{ old('alt_text') }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                @error('alt_text')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2">
                <label for="image_id" class="block text-sm font-medium">Target image (thumbnails only)</label>
                <select id="image_id" name="image_id" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    <option value="">Choose an image</option>
                    @foreach ($images as $image)
                        <option value="{{ $image->id }}" @selected((string) old('image_id') === (string) $image->id)>{{ $image->book?->title }} — {{ ucfirst($image->role) }} #{{ $image->id }}</option>
                    @endforeach
                </select>
                @error('image_id')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Upload</button>
            <a href="{{ route('admin.files.index') }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
        </div>
    </form>
@endsection
