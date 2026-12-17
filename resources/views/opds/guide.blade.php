@extends('layouts.app')

@section('title', 'OPDS guide — Kitablar')

@section('content')
    <div class="max-w-3xl">
        <h1 class="text-3xl font-bold tracking-tight">OPDS guide</h1>
        <p class="mt-3 text-stone-700 dark:text-stone-300">
            OPDS (Open Publication Distribution System) is a standard feed format. Reading apps
            that support it can browse the Kitablar catalogue and open or download the books it
            offers, alongside your other libraries.
        </p>

        <section class="mt-8" aria-labelledby="opds-steps-heading">
            <h2 id="opds-steps-heading" class="text-xl font-semibold tracking-tight">Add the catalogue to a reading app</h2>
            <ol class="mt-3 list-decimal space-y-2 ps-5 text-stone-700 dark:text-stone-300">
                <li>Open your reading app's catalogue or library settings.</li>
                <li>Choose to add a catalogue (some apps call it an OPDS feed or catalog).</li>
                <li>Paste the feed URL below.</li>
            </ol>
        </section>

        <section class="mt-8" aria-labelledby="opds-feed-url-heading">
            <h2 id="opds-feed-url-heading" class="text-xl font-semibold tracking-tight">Feed URL</h2>
            <p class="mt-2 text-stone-700 dark:text-stone-300">
                Copy this address into your reading app. It is the full address of the catalogue feed.
            </p>

            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center" data-copy-group>
                <label for="opds-feed-url" class="sr-only">OPDS feed URL</label>
                <input
                    id="opds-feed-url"
                    type="text"
                    readonly
                    value="{{ $feedUrl }}"
                    class="w-full min-w-0 rounded-md border border-stone-300 bg-white px-3 py-2 font-mono text-sm text-stone-900 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
                <button
                    type="button"
                    data-copy-target="opds-feed-url"
                    class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800"
                >
                    Copy
                </button>
            </div>
            <p class="mt-2 text-sm text-stone-500 dark:text-stone-400" data-copy-status aria-live="polite"></p>

            <p class="mt-3 text-sm text-stone-600 dark:text-stone-400">
                The feed itself is machine-readable XML. If you only want to look at it, open the
                <a href="{{ route('opds.index') }}" class="rounded-sm text-emerald-700 underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">OPDS feed (XML)</a>.
            </p>
        </section>
    </div>
@endsection
