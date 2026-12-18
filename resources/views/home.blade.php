@extends('layouts.app')

@section('title', 'Kitablar — Azerbaijani Digital Library')

@section('content')
    <section class="overflow-hidden rounded-2xl border border-emerald-200 bg-emerald-50 p-6 shadow-sm sm:p-8 dark:border-emerald-900 dark:bg-emerald-950/40" aria-labelledby="home-heading">
        <h1 id="home-heading" class="text-3xl font-bold tracking-tight sm:text-4xl">Explore books in Azerbaijani Turkish and other languages</h1>
        <p class="mt-3 max-w-2xl text-stone-700 dark:text-stone-300">
            Search by title, author, or translator. Read online or download books in the formats available.
        </p>

        <form method="GET" action="{{ route('books.index') }}" role="search" class="mt-6 flex max-w-2xl flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <label for="home-search" class="block text-sm font-medium">Search the catalogue</label>
                <input
                    id="home-search"
                    name="q"
                    type="search"
                    dir="auto"
                    autocomplete="off"
                    maxlength="100"
                    class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2.5 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
            </div>
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Search
            </button>
        </form>

        <p class="mt-4">
            <a href="{{ route('books.index') }}" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Browse all books
            </a>
        </p>
    </section>

    @if ($featured->isNotEmpty())
        <section class="mt-12" aria-labelledby="featured-heading">
            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-400">Editor's picks</p>
            <h2 id="featured-heading" class="mt-1 text-2xl font-bold tracking-tight">Featured books</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">Selected by the catalogue editors.</p>

            <ul role="list" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
                @foreach ($featured as $book)
                    <li>
                        @include('books.partials.card', ['book' => $book])
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="mt-12 border-t border-stone-200 pt-8 dark:border-stone-800" aria-labelledby="recent-heading">
        <h2 id="recent-heading" class="text-2xl font-bold tracking-tight">Recent in the catalogue.</h2>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            The catalogue records most recently updated. This is not a publication date.
        </p>

        @if ($recent->isEmpty())
            <p class="mt-5 text-stone-600 dark:text-stone-400">
                No published books are available yet.
            </p>
        @else
            <ul role="list" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
                @foreach ($recent as $book)
                    <li>
                        @include('books.partials.card', ['book' => $book])
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($languages->isNotEmpty())
        <section class="mt-12 border-t border-stone-200 pt-8 dark:border-stone-800" aria-labelledby="languages-heading">
            <h2 id="languages-heading" class="text-2xl font-bold tracking-tight">Browse by language</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                Open the catalogue filtered to a language.
            </p>

            <ul role="list" class="mt-5 flex flex-wrap gap-2">
                @foreach ($languages as $language)
                    <li>
                        <a href="{{ route('books.index', ['lang' => $language->code]) }}" class="inline-block rounded-full border border-stone-200 bg-white px-3 py-1 text-sm hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:bg-stone-900 dark:hover:bg-stone-800">
                            {{ $language->label }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section lang="fa" dir="rtl" class="mt-12 border-t border-stone-200 pt-8 dark:border-stone-800" aria-labelledby="lessons-heading">
        <h2 id="lessons-heading" class="text-2xl font-bold tracking-tight">آموزش صحیح و اصولی زبان ترکی آذربایجانی</h2>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            این درس‌ها بر پایهٔ منابع دستور زبان و زبان‌شناسی ترکی آذربایجانی تدوین شده‌اند. ترکی آذربایجانی و ترکی استانبولی دو زبان خویشاوند اما متمایزند؛ در این مجموعه، ساختار و کاربرد زبان با مثال‌ها و اصطلاحات خودِ ترکی آذربایجانی توضیح داده می‌شود.
        </p>
        <p class="mt-4">
            <a
                href="{{ route('lessons.index') }}"
                class="rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300"
            >
                مشاهدهٔ فهرست درس‌ها
            </a>
        </p>
    </section>
@endsection
