@csrf

<div class="grid gap-5">
    <div>
        <label for="name" class="block text-sm font-medium">Name</label>
        <input id="name" name="name" type="text" required maxlength="255" value="{{ old('name', $author->name) }}" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        @error('name')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
    </div>
</div>

<div class="mt-6 flex flex-wrap gap-3">
    <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Save author</button>
    <a href="{{ route('admin.authors.index') }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
</div>
