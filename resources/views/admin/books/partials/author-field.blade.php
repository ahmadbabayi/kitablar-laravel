<div class="sm:col-span-2">
    <label for="authors" class="block text-sm font-medium">Authors</label>
    <input
        id="authors"
        name="authors"
        type="text"
        value="{{ $authorField }}"
        dir="auto"
        aria-describedby="authors_help"
        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950"
    >
    <p id="authors_help" class="mt-1 text-sm text-stone-500 dark:text-stone-400">
        Separate names with a comma (<span dir="ltr">,</span>) or a Persian comma (<span dir="ltr">،</span>).
        Wrap a name in double quotes to keep a comma inside it, for example <span dir="ltr">"Smith, John"</span>.
        Names keep the order you enter them in. Leave the field blank to remove every author from this book.
        A name that matches nobody yet creates a new person record when you save.
    </p>
    @error('authors')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror

    @if ($authorAmbiguity !== [])
        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <p class="font-medium">Some names match more than one person.</p>
            <p class="mt-1">Choose who you mean for each one below. Nothing is saved until every ambiguous name is resolved.</p>

            <div class="mt-3 space-y-4">
                @foreach ($authorAmbiguity as $occurrence)
                    <div>
                        <label for="author_choice-{{ $occurrence['index'] }}" class="block font-medium">{{ $occurrence['message'] }}</label>
                        <select
                            id="author_choice-{{ $occurrence['index'] }}"
                            name="author_choice[{{ $occurrence['index'] }}]"
                            class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                        >
                            <option value="">Choose a person…</option>
                            @foreach ($occurrence['candidates'] as $candidate)
                                <option value="{{ $candidate['id'] }}" @selected((string) old('author_choice.'.$occurrence['index']) === (string) $candidate['id'])>
                                    {{ $candidate['name'] }} (Person #{{ $candidate['id'] }}) — {{ $candidate['summary'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <p class="mt-3">
                Not the right person?
                <a href="{{ route('admin.authors.create') }}" class="font-medium underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Create a new person in the Authors section</a>,
                then save again to see them here.
            </p>
        </div>
    @endif
</div>
