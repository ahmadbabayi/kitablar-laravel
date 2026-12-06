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
            @if ($searchActive || $selectedLanguage)
                {{ $books->total() }} {{ \Illuminate\Support\Str::plural('result', $books->total()) }}
                @if ($searchActive) for “{{ $query }}” @endif
                @if ($selectedLanguage) in {{ $selectedLanguage->label }} @endif
            @else
                {{ $books->total() }} {{ \Illuminate\Support\Str::plural('book', $books->total()) }}
            @endif
        </p>
    </div>

    <form method="GET" action="{{ route('books.index') }}" role="search" class="mb-8 rounded-xl border border-stone-200 bg-white p-4 shadow-sm dark:border-stone-800 dark:bg-stone-900">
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

            <div class="flex flex-wrap gap-2">
                <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                    Search
                </button>
                @if ($searchActive)
                    <a href="{{ route('books.index', $selectedLanguageCode !== null ? ['lang' => $selectedLanguageCode] : []) }}" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                        Clear search
                    </a>
                @endif
            </div>
        </div>
    </form>

    @if ($searchError || $languageError)
        <div role="alert" class="mb-6 space-y-1 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
            @if ($searchError)
                <p>{{ $searchError }}</p>
            @endif
            @if ($languageError)
                <p>{{ $languageError }}</p>
            @endif
        </div>
    @endif

    @if ($books->isEmpty())
        <p class="rounded-lg border border-stone-200 bg-white p-6 dark:border-stone-800 dark:bg-stone-900" @if ($searchActive) dir="auto" @endif>
            @if ($searchActive && $selectedLanguage)
                No books matched “{{ $query }}” in {{ $selectedLanguage->label }}. Try a different search or language.
            @elseif ($searchActive)
                No books matched “{{ $query }}”. Try a different title, author or translator name.
            @elseif ($selectedLanguage)
                No books matched the selected language ({{ $selectedLanguage->label }}). Try another language.
            @else
                No published books are available yet.
            @endif
        </p>
    @else
        <ul role="list" class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($books as $book)
                <li>
                    <article
                        dir="{{ $book->direction() }}"
                        lang="{{ $book->htmlLang() }}"
                        class="flex h-full gap-4 rounded-xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-stone-300 dark:border-stone-800 dark:bg-stone-900 dark:hover:border-stone-700"
                    >
                        <div class="w-24 shrink-0 sm:w-28">
                            <a href="{{ route('books.show', $book->slug) }}" class="block rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600" tabindex="-1" aria-hidden="true">
                                @include('books.partials.cover', ['book' => $book, 'thumbnail' => true, 'alt' => ''])
                            </a>
                        </div>

                        <div class="flex min-w-0 flex-1 flex-col">
                            <h2 class="text-lg font-semibold leading-snug">
                                <a href="{{ route('books.show', $book->slug) }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                                    {{ $book->title }}
                                </a>
                            </h2>

                            @if ($book->authors->isNotEmpty())
                                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                                    {{ $book->authors->pluck('name')->join(', ') }}
                                </p>
                            @endif

                            @if ($book->language)
                                <p class="mt-2 text-xs uppercase tracking-wide text-stone-500 dark:text-stone-400">
                                    {{ $book->language->label }}
                                </p>
                            @endif

                            @php
                                $formats = $book->files
                                    ->filter(fn ($file) => $file->isDownloadable())
                                    ->pluck('format')
                                    ->map(fn ($format) => strtoupper($format))
                                    ->unique()
                                    ->sort()
                                    ->values();
                            @endphp

                            @if ($formats->isNotEmpty())
                                <p class="mt-auto pt-3 text-xs font-medium text-stone-500 dark:text-stone-400">
                                    Available: {{ $formats->join(', ') }}
                                </p>
                            @endif
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>

        <div class="mt-10">
            {{ $books->links() }}
        </div>
    @endif
@endsection
