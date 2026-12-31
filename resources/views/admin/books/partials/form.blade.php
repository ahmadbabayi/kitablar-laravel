@csrf

<div class="grid gap-5 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <label for="title" class="block text-sm font-medium">Title</label>
        <input id="title" name="title" type="text" required maxlength="255" value="{{ old('title', $book->title) }}" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('title')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="slug" class="block text-sm font-medium">Slug</label>
        <input id="slug" name="slug" type="text" maxlength="255" value="{{ old('slug', $book->slug) }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">Leave blank to generate one. Changing it changes the public URL.</p>
        @error('slug')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="language_id" class="block text-sm font-medium">Language</label>
        <select id="language_id" name="language_id" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            <option value="">No language</option>
            @foreach ($languages as $language)
                <option value="{{ $language->id }}" @selected((string) old('language_id', $book->language_id) === (string) $language->id)>{{ $language->label }} ({{ $language->code }})</option>
            @endforeach
        </select>
        @error('language_id')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="isbn" class="block text-sm font-medium">ISBN</label>
        <input id="isbn" name="isbn" type="text" maxlength="100" value="{{ old('isbn', $book->isbn) }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('isbn')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="status" class="block text-sm font-medium">Status</label>
        <select id="status" name="status" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
            <option value="draft" @selected(old('status', $book->status) === 'draft')>Draft</option>
            <option value="published" @selected(old('status', $book->status) === 'published')>Published</option>
        </select>
        @error('status')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div class="sm:col-span-2">
        <label for="keywords" class="block text-sm font-medium">Keywords</label>
        <input id="keywords" name="keywords" type="text" maxlength="1000" value="{{ old('keywords', $book->keywords) }}" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('keywords')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <div class="sm:col-span-2">
        <label for="description" class="block text-sm font-medium">Description</label>
        <textarea id="description" name="description" rows="8" maxlength="20000" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">{{ old('description', $book->description) }}</textarea>
        @error('description')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="allow_comments" value="1" @checked(old('allow_comments', $book->allow_comments)) class="rounded border-stone-300">
        Allow comments
    </label>

    @isset($authorField)
        @include('admin.books.partials.author-field')
    @endisset
</div>

<div class="mt-6 flex flex-wrap gap-3">
    <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
        Save book
    </button>
    <a href="{{ route('admin.books.index') }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
</div>
