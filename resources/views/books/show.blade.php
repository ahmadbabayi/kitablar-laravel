@extends('layouts.app')

@section('title', $book->title.' — Kitablar')

@section('meta')
    @php
        $authorNames = $book->authors->pluck('name')->join(', ');
        $bookDescription = trim(
            $book->title
            .($authorNames !== '' ? ' by '.$authorNames : '')
            .($book->language ? ' ('.$book->language->label.')' : '')
            .' — read online or download from Kitablar.'
        );
        $ogImage = $book->hasCover()
            ? route('books.cover', $book->slug)
            : url('images/og-cover.jpg');
    @endphp
    <meta name="description" content="{{ $bookDescription }}">
    <meta property="og:title" content="{{ $book->title }} — Kitablar">
    <meta property="og:description" content="{{ $bookDescription }}">
    <meta property="og:type" content="book">
    <meta property="og:url" content="{{ route('books.show', $book->slug) }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $book->title }} — Kitablar">
    <meta name="twitter:description" content="{{ $bookDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <link rel="canonical" href="{{ route('books.show', $book->slug) }}">
@endsection

@section('content')
    <nav class="mb-6 text-sm" aria-label="Breadcrumb">
        <a href="{{ route('books.index') }}" class="rounded-sm text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">
            Books
        </a>
        <span class="mx-2 text-stone-400" aria-hidden="true">/</span>
        <span class="text-stone-600 dark:text-stone-400">{{ $book->title }}</span>
    </nav>

    <article dir="{{ $book->direction() }}" lang="{{ $book->htmlLang() }}" class="grid gap-8 lg:grid-cols-[minmax(0,18rem)_minmax(0,1fr)]">
        <div class="mx-auto w-full max-w-xs lg:mx-0">
            @include('books.partials.cover', ['book' => $book, 'thumbnail' => false, 'alt' => $book->title.' cover'])
        </div>

        <div class="min-w-0">
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $book->title }}</h1>

            @php
                $shareUrl = route('books.show', $book->slug);
                $shareAuthorNames = $book->authors->pluck('name')->join(', ');
                $shareText = $book->title.($shareAuthorNames !== '' ? ' — '.$shareAuthorNames : '');
                $telegramShareUrl = 'https://t.me/share/url?url='.rawurlencode($shareUrl).'&text='.rawurlencode($shareText);
                $xShareUrl = 'https://twitter.com/intent/tweet?text='.rawurlencode($shareText).'&url='.rawurlencode($shareUrl);
            @endphp
            <div class="mt-4 flex flex-wrap items-center gap-2" data-copy-group>
                <button
                    type="button"
                    data-copy-target="book-share-url"
                    aria-label="Copy link to this book"
                    class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800"
                >
                    Copy link
                </button>
                <a
                    href="{{ $telegramShareUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Share on Telegram"
                    class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800"
                >
                    Telegram
                </a>
                <a
                    href="{{ $xShareUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Share on X"
                    class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800"
                >
                    X
                </a>
                <input id="book-share-url" type="text" readonly tabindex="-1" aria-hidden="true" value="{{ $shareUrl }}" class="sr-only">
                <span data-copy-status aria-live="polite" class="text-xs text-emerald-700 dark:text-emerald-400"></span>
            </div>

            <dl class="mt-6 grid gap-4 sm:grid-cols-2">
                @if ($book->authors->isNotEmpty())
                    <div>
                        <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Authors</dt>
                        <dd class="mt-1">
                            @foreach ($book->authors as $author)
                                <a href="{{ route('books.index', ['author' => $author->id]) }}" class="rounded-sm text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">{{ $author->name }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </dd>
                    </div>
                @endif

                @if ($book->translators->isNotEmpty())
                    <div>
                        <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Translators</dt>
                        <dd class="mt-1">{{ $book->translators->pluck('name')->join(', ') }}</dd>
                    </div>
                @endif

                @if ($book->language)
                    <div>
                        <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Language</dt>
                        <dd class="mt-1">{{ $book->language->label }}</dd>
                    </div>
                @endif

                @if ($book->isbn)
                    <div>
                        <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">ISBN</dt>
                        <dd class="mt-1">{{ $book->isbn }}</dd>
                    </div>
                @endif
            </dl>

            @if ($book->tags->isNotEmpty())
                <div class="mt-6">
                    <h2 class="text-sm font-medium text-stone-500 dark:text-stone-400">Tags</h2>
                    <ul role="list" class="mt-2 flex flex-wrap gap-2">
                        @foreach ($book->tags as $tag)
                            <li>
                                <a href="{{ route('books.index', ['tag' => $tag->id]) }}" class="inline-block rounded-full border border-stone-200 bg-white px-3 py-1 text-sm hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:bg-stone-900 dark:hover:bg-stone-800">
                                    {{ $tag->name }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($book->description)
                <section class="mt-8" aria-labelledby="description-heading">
                    <h2 id="description-heading" class="text-lg font-semibold">Description</h2>
                    <p class="mt-2 whitespace-pre-line leading-relaxed text-stone-700 dark:text-stone-300">{{ $book->description }}</p>
                </section>
            @endif

            @php
                $downloads = $book->files->filter(fn ($file) => $file->isDownloadable())->values();
            @endphp

            @if ($readableEpub)
                <section class="mt-8" aria-labelledby="read-online-heading">
                    <h2 id="read-online-heading" class="text-lg font-semibold">Read online</h2>
                    <p class="mt-2 text-stone-600 dark:text-stone-400">
                        Open the EPUB in the browser without downloading it.
                    </p>
                    <a
                        href="{{ route('books.reader.show', [$book->slug, $readableEpub->id]) }}"
                        class="mt-3 inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                    >
                        Read online
                    </a>
                </section>
            @endif

            <section class="mt-8" aria-labelledby="downloads-heading">
                <h2 id="downloads-heading" class="text-lg font-semibold">Downloads</h2>

                @if ($downloads->isEmpty())
                    <p class="mt-2 text-stone-600 dark:text-stone-400">
                        No downloadable formats are available for this book.
                    </p>
                @else
                    <ul role="list" class="mt-3 divide-y divide-stone-200 overflow-hidden rounded-lg border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                        @foreach ($downloads as $file)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                <span class="min-w-0 break-words text-sm">
                                    {{ $file->original_name }}
                                </span>
                                <a
                                    href="{{ route('books.files.download', [$book->slug, $file->id]) }}"
                                    class="inline-flex items-center rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                                >
                                    Download {{ strtoupper($file->format) }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="mt-8" aria-labelledby="favorite-heading">
                <h2 id="favorite-heading" class="text-lg font-semibold">Favorites</h2>
                @auth
                    @if ($isFavorited)
                        <form method="POST" action="{{ route('account.favorites.destroy', $book->id) }}" class="mt-3">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                                Remove from favorites
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('account.favorites.store', $book->id) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                                Add to favorites
                            </button>
                        </form>
                    @endif
                @else
                    <p class="mt-2 text-stone-600 dark:text-stone-400">
                        <a href="{{ route('login') }}" class="rounded-sm text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">Log in</a>
                        to save this book to your favorites.
                    </p>
                @endauth
            </section>
        </div>
    </article>

    @if ($relatedBooks->isNotEmpty())
        <section class="mt-12 border-t border-stone-200 pt-8 dark:border-stone-800" aria-labelledby="related-heading">
            <h2 id="related-heading" class="text-2xl font-bold tracking-tight">Related books</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">More books you may like</p>

            <ul role="list" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
                @foreach ($relatedBooks as $relatedBook)
                    <li>
                        @include('books.partials.card', ['book' => $relatedBook])
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
