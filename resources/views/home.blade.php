@extends('layouts.app')

@section('title', 'Kitablar — Local book catalogue')

@section('content')
    <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm sm:p-10 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="home-heading">
        <p class="text-sm font-medium uppercase tracking-wide text-emerald-700 dark:text-emerald-400">Kitablar</p>
        <h1 id="home-heading" class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">A local catalogue of books</h1>
        <p class="mt-3 max-w-2xl text-stone-600 dark:text-stone-400">
            Kitablar is a private collection of published books. Browse the catalogue, search by
            title, author or translator, and read or download the formats each book offers.
        </p>

        <form method="GET" action="{{ route('books.index') }}" role="search" class="mt-6 flex max-w-xl flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <label for="home-search" class="block text-sm font-medium">Search the catalogue</label>
                <input
                    id="home-search"
                    name="q"
                    type="search"
                    dir="auto"
                    autocomplete="off"
                    maxlength="100"
                    class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
            </div>
            <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Search
            </button>
        </form>

        <p class="mt-4">
            <a href="{{ route('books.index') }}" class="rounded-sm font-medium text-emerald-700 underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">
                Browse the full catalogue
            </a>
        </p>
    </section>

    @if ($featured->isNotEmpty())
        <section class="mt-10" aria-labelledby="featured-heading">
            <h2 id="featured-heading" class="text-2xl font-bold tracking-tight">Featured books</h2>
            <p class="mt-1 text-stone-600 dark:text-stone-400">Selected by the catalogue editors.</p>
            <ul role="list" class="mt-5 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($featured as $book)
                    <li>
                        @include('books.partials.card', ['book' => $book])
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="mt-10" aria-labelledby="recent-heading">
        <h2 id="recent-heading" class="text-2xl font-bold tracking-tight">Recent in the catalogue.</h2>
        <p class="mt-1 text-stone-600 dark:text-stone-400">
            The catalogue records most recently updated. This is not a publication date.
        </p>

        @if ($recent->isEmpty())
            <p class="mt-5 rounded-lg border border-stone-200 bg-white p-6 dark:border-stone-800 dark:bg-stone-900">
                No published books are available yet.
            </p>
        @else
            <ul role="list" class="mt-5 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($recent as $book)
                    <li>
                        @include('books.partials.card', ['book' => $book])
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
