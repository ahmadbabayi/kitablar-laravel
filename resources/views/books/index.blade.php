@extends('layouts.app')

@section('title', 'Catalogue — Kitablar')

@section('content')
    <div class="mb-8 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Catalogue</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">
                Published books available in this local collection.
            </p>
        </div>
        <p class="text-sm text-stone-500 dark:text-stone-400" @if ($searchActive) dir="auto" @endif>
            @if ($searchActive || $selectedLanguage || $selectedFormat || $selectedTag || $selectedAuthor)
                {{ $books->total() }} {{ \Illuminate\Support\Str::plural('result', $books->total()) }}
                @if ($searchActive) for “{{ $query }}” @endif
                @if ($selectedAuthor) by {{ $selectedAuthor->name }} @endif
                @if ($selectedLanguage) in {{ $selectedLanguage->label }} @endif
                @if ($selectedFormat) as {{ strtoupper($selectedFormat) }} @endif
                @if ($selectedTag) in tag “{{ $selectedTag->name }}” @endif
            @else
                {{ $books->total() }} {{ \Illuminate\Support\Str::plural('book', $books->total()) }}
            @endif
        </p>
    </div>

    <form method="GET" action="{{ route('books.index') }}" role="search" class="mb-8 rounded-xl border border-stone-200 bg-white p-4 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @if ($selectedTag)
            <input type="hidden" name="tag" value="{{ $selectedTag->id }}">
        @endif
        @if ($selectedAuthor)
            <input type="hidden" name="author" value="{{ $selectedAuthor->id }}">
        @endif
        <p class="text-sm font-medium">Search the catalogue</p>
        <p id="catalogue-search-help" class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            Search titles, authors and translators. Matching is literal and script-specific.
        </p>

        <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <label for="catalogue-search" class="block text-sm font-medium">Search</label>
                <input
                    id="catalogue-search"
                    name="q"
                    type="search"
                    value="{{ $query }}"
                    maxlength="{{ $maxSearchLength }}"
                    dir="auto"
                    autocomplete="off"
                    aria-describedby="catalogue-search-help"
                    class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
            </div>

            <div class="sm:w-64">
                <label for="catalogue-language" class="block text-sm font-medium">Language</label>
                <select
                    id="catalogue-language"
                    name="lang"
                    class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
                    <option value="" @selected($selectedLanguageCode === null)>All languages</option>
                    @foreach ($languages as $language)
                        <option value="{{ $language->code }}" @selected($selectedLanguageCode === $language->code)>{{ $language->label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:w-48">
                <label for="catalogue-format" class="block text-sm font-medium">Format</label>
                <select
                    id="catalogue-format"
                    name="format"
                    class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
                    <option value="" @selected($selectedFormat === null)>All formats</option>
                    @foreach ($formats as $format)
                        <option value="{{ $format }}" @selected($selectedFormat === $format)>{{ strtoupper($format) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                    Search
                </button>
                @if ($searchActive)
                    <a href="{{ route('books.index', array_filter(['lang' => $selectedLanguageCode, 'format' => $selectedFormat, 'tag' => $selectedTag?->id, 'author' => $selectedAuthor?->id], fn ($value) => $value !== null)) }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                        Clear search
                    </a>
                @endif
            </div>
        </div>
    </form>

    @if ($selectedAuthor)
        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-lg border border-stone-200 bg-white p-4 text-sm dark:border-stone-800 dark:bg-stone-900">
            <span>Filtered by author <strong>{{ $selectedAuthor->name }}</strong></span>
            <a href="{{ route('books.index', array_filter(['q' => $query !== '' ? $query : null, 'lang' => $selectedLanguageCode, 'format' => $selectedFormat, 'tag' => $selectedTag?->id], fn ($value) => $value !== null)) }}" class="rounded-md border border-stone-300 px-3 py-1 text-xs font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                Clear author
            </a>
        </div>
    @endif

    @if ($selectedTag)
        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-lg border border-stone-200 bg-white p-4 text-sm dark:border-stone-800 dark:bg-stone-900">
            <span>Filtered by tag <strong>{{ $selectedTag->name }}</strong></span>
            <a href="{{ route('books.index', array_filter(['q' => $query !== '' ? $query : null, 'lang' => $selectedLanguageCode, 'format' => $selectedFormat, 'author' => $selectedAuthor?->id], fn ($value) => $value !== null)) }}" class="rounded-md border border-stone-300 px-3 py-1 text-xs font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                Clear tag
            </a>
        </div>
    @endif

    @if ($searchError || $languageError || $formatError || $tagError || $authorError)
        <div role="alert" class="mb-6 space-y-1 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
            @if ($searchError)
                <p>{{ $searchError }}</p>
            @endif
            @if ($languageError)
                <p>{{ $languageError }}</p>
            @endif
            @if ($formatError)
                <p>{{ $formatError }}</p>
            @endif
            @if ($tagError)
                <p>{{ $tagError }}</p>
            @endif
            @if ($authorError)
                <p>{{ $authorError }}</p>
            @endif
        </div>
    @endif

    @if ($books->isEmpty())
        <p class="rounded-lg border border-stone-200 bg-white p-6 dark:border-stone-800 dark:bg-stone-900" @if ($searchActive) dir="auto" @endif>
            @if ($selectedAuthor && ! $searchActive && ! $selectedLanguage && ! $selectedFormat && ! $selectedTag)
                No books matched the selected author ({{ $selectedAuthor->name }}). Try another author.
            @elseif ($selectedAuthor && $selectedTag && ! $searchActive && ! $selectedLanguage && ! $selectedFormat)
                No books matched the selected author and tag. Try different filters.
            @elseif ($selectedTag && ! $searchActive && ! $selectedLanguage && ! $selectedFormat && ! $selectedAuthor)
                No books matched the selected tag ({{ $selectedTag->name }}). Try another tag.
            @elseif ($searchActive && $selectedLanguage && $selectedFormat)
                No books matched “{{ $query }}” in {{ $selectedLanguage->label }} as {{ strtoupper($selectedFormat) }}. Try different filters.
            @elseif ($searchActive && $selectedLanguage)
                No books matched “{{ $query }}” in {{ $selectedLanguage->label }}. Try a different search or language.
            @elseif ($searchActive && $selectedFormat)
                No books matched “{{ $query }}” as {{ strtoupper($selectedFormat) }}. Try a different search or format.
            @elseif ($searchActive)
                No books matched “{{ $query }}”. Try a different title, author or translator name.
            @elseif ($selectedLanguage && $selectedFormat)
                No books matched {{ $selectedLanguage->label }} as {{ strtoupper($selectedFormat) }}. Try another language or format.
            @elseif ($selectedLanguage)
                No books matched the selected language ({{ $selectedLanguage->label }}). Try another language.
            @elseif ($selectedFormat)
                No books matched the selected format ({{ strtoupper($selectedFormat) }}). Try another format.
            @else
                No published books are available yet.
            @endif
        </p>
    @else
        <ul role="list" class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($books as $book)
                <li>
                    @include('books.partials.card', ['book' => $book])
                </li>
            @endforeach
        </ul>

        <div class="mt-10">
            {{ $books->links() }}
        </div>
    @endif
@endsection
