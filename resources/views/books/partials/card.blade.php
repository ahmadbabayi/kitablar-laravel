@php
    /** @var \App\Models\Book $book */
    $formats = $book->files
        ->filter(fn ($file) => $file->isDownloadable())
        ->pluck('format')
        ->map(fn ($format) => strtoupper($format))
        ->unique()
        ->sort()
        ->values();
@endphp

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
        <h3 class="text-lg font-semibold leading-snug">
            <a href="{{ route('books.show', $book->slug) }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                {{ $book->title }}
            </a>
        </h3>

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

        @if ($formats->isNotEmpty())
            <ul role="list" class="mt-auto flex flex-wrap items-center gap-1.5 pt-3 text-xs font-medium text-stone-600 dark:text-stone-300">
                <li class="sr-only">Available formats:</li>
                @foreach ($formats as $format)
                    <li class="rounded border border-stone-300 px-1.5 py-0.5 dark:border-stone-600">{{ $format }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</article>
