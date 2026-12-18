@extends('layouts.app')

@section('title', 'About Kitablar — Kitablar')

@section('content')
    <div class="max-w-3xl">
        <h1 class="text-3xl font-bold tracking-tight">About Kitablar</h1>
        <p class="mt-3 text-stone-700 dark:text-stone-300">
            Kitablar is a catalogue of books in Azerbaijani Turkish and other languages. Visitors
            can search by title, author, or translator, and read books online or download them in
            the formats available.
        </p>

        <section class="mt-8" aria-labelledby="about-actions-heading">
            <h2 id="about-actions-heading" class="text-xl font-semibold tracking-tight">What you can do here</h2>
            <ul class="mt-3 list-disc space-y-2 ps-5 text-stone-700 dark:text-stone-300">
                <li>Search the catalogue by title, author, or translator.</li>
                <li>Browse all books, or narrow the catalogue to a single language.</li>
                <li>Read books online in the browser or download the formats offered.</li>
                <li>Add the catalogue to a reading app with the
                    <a href="{{ route('opds.guide') }}" class="rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300">OPDS guide</a>.
                </li>
                <li>Send a message to the catalogue administrators through the
                    <a href="{{ route('contact.show') }}" class="rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300">contact page</a>.
                </li>
            </ul>
        </section>

        <section class="mt-8 border-t border-stone-200 pt-8 dark:border-stone-800" aria-labelledby="about-telegram-heading">
            <h2 id="about-telegram-heading" class="text-xl font-semibold tracking-tight">Follow Kitablar</h2>
            <p class="mt-2 text-stone-700 dark:text-stone-300">
                Kitablar also has a Telegram channel you can follow:
                <a href="https://t.me/kitablar" class="inline-flex items-center gap-2 rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300">
                    <img src="{{ asset('images/telegram.png') }}" alt="" width="20" height="20" class="h-5 w-5">
                    <span>Kitablar on Telegram</span>
                </a>.
            </p>
        </section>

        <section class="mt-8 border-t border-stone-200 pt-8 dark:border-stone-800" aria-labelledby="about-search-heading">
            <h2 id="about-search-heading" class="text-xl font-semibold tracking-tight">Start with the catalogue</h2>
            <p class="mt-2 text-stone-700 dark:text-stone-300">
                The catalogue records the books and files served privately from this site.
            </p>
            <p class="mt-4">
                <a href="{{ route('books.index') }}" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                    Browse all books
                </a>
            </p>
        </section>
    </div>
@endsection
