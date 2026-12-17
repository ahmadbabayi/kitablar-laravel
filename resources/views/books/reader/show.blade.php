@php($showFooter = false)

@extends('layouts.app')

@section('title', 'Read '.$book->title.' — Kitablar')

@section('content')
    <div dir="{{ $book->direction() }}" lang="{{ $book->htmlLang() }}">
        <nav class="mb-4 text-sm" aria-label="Breadcrumb">
            <a href="{{ route('books.index') }}" class="rounded-sm text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">Catalogue</a>
            <span class="mx-2 text-stone-400" aria-hidden="true">/</span>
            <a href="{{ route('books.show', $book->slug) }}" class="rounded-sm text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">{{ $book->title }}</a>
            <span class="mx-2 text-stone-400" aria-hidden="true">/</span>
            <span class="text-stone-600 dark:text-stone-400">Read online</span>
        </nav>

        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Read online</h1>
                <p class="text-sm text-stone-600 dark:text-stone-400">{{ $book->title }}</p>
            </div>
            <a
                href="{{ route('books.files.download', [$book->slug, $file->id]) }}"
                class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800"
            >
                Download EPUB
            </a>
        </div>

        <div class="overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 p-3 dark:border-stone-800">
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        id="reader-prev"
                        data-reader-action="prev"
                        class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 disabled:cursor-not-allowed disabled:opacity-50 dark:border-stone-700 dark:hover:bg-stone-800"
                        aria-label="Previous page"
                    >
                        Previous
                    </button>
                    <button
                        type="button"
                        id="reader-next"
                        data-reader-action="next"
                        class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 disabled:cursor-not-allowed disabled:opacity-50 dark:border-stone-700 dark:hover:bg-stone-800"
                        aria-label="Next page"
                    >
                        Next
                    </button>
                </div>
                <p id="reader-progress" class="text-sm text-stone-600 dark:text-stone-400" aria-live="polite">Loading book…</p>
            </div>

            <div id="reader-error" class="hidden p-6 text-sm text-red-800 dark:text-red-200" role="alert">
                <p class="font-medium">This EPUB could not be opened in the browser.</p>
                <p class="mt-1">You can still download the file and read it in an EPUB reader.</p>
                <p class="mt-3">
                    <a href="{{ route('books.files.download', [$book->slug, $file->id]) }}" class="underline">Download the EPUB</a>
                </p>
            </div>

            <iframe
                id="reader-frame"
                src="{{ route('books.reader.frame', [$book->slug, $file->id]) }}"
                title="Book content: {{ $book->title }}"
                sandbox="allow-scripts"
                referrerpolicy="no-referrer"
                class="h-[70vh] min-h-[28rem] w-full border-0"
            ></iframe>

            <noscript>
                <p class="p-4 text-sm text-stone-700 dark:text-stone-300">
                    The online reader needs JavaScript. You can download the EPUB instead.
                </p>
            </noscript>
        </div>

        <p class="mt-3 text-sm text-stone-500 dark:text-stone-400">
            Use the Previous and Next buttons, or the left and right arrow keys, to move through the book.
        </p>
    </div>

    <script>
        (function () {
            var frame = document.getElementById('reader-frame');
            var prev = document.getElementById('reader-prev');
            var next = document.getElementById('reader-next');
            var progress = document.getElementById('reader-progress');
            var error = document.getElementById('reader-error');
            var direction = @json($book->direction());
            var started = false;

            function send(action) {
                if (!frame || !frame.contentWindow) {
                    return;
                }
                frame.contentWindow.postMessage({ type: 'reader:' + action }, '*');
            }

            function setDisabled(button, disabled) {
                if (button) {
                    button.disabled = !!disabled;
                }
            }

            prev.addEventListener('click', function () { send('prev'); });
            next.addEventListener('click', function () { send('next'); });

            window.addEventListener('message', function (event) {
                if (!frame || event.source !== frame.contentWindow || !event.data || typeof event.data !== 'object') {
                    return;
                }

                if (event.data.type === 'reader:ready') {
                    started = true;
                    progress.textContent = 'Ready';
                }

                if (event.data.type === 'reader:location') {
                    var page = Number(event.data.page) || 0;
                    var total = Number(event.data.total) || 0;
                    progress.textContent = total > 0 ? 'Page ' + page + ' of ' + total : 'Page ' + page;
                    setDisabled(prev, !!event.data.atStart);
                    setDisabled(next, !!event.data.atEnd);
                }

                if (event.data.type === 'reader:error') {
                    error.classList.remove('hidden');
                    frame.classList.add('hidden');
                    progress.textContent = 'Reader unavailable';
                    setDisabled(prev, true);
                    setDisabled(next, true);
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.altKey || event.ctrlKey || event.metaKey) {
                    return;
                }

                if (event.key === 'ArrowLeft') {
                    event.preventDefault();
                    send(direction === 'rtl' ? 'next' : 'prev');
                } else if (event.key === 'ArrowRight') {
                    event.preventDefault();
                    send(direction === 'rtl' ? 'prev' : 'next');
                }
            });

            window.setTimeout(function () {
                if (!started && progress.textContent === 'Loading book…') {
                    progress.textContent = 'Still loading…';
                }
            }, 8000);
        })();
    </script>
@endsection
