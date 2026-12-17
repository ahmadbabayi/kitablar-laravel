@php
    /** @var \App\Models\Book $book */
    $label = $label ?? 'No cover available';
    $title = trim((string) $book->title);
    $authorNames = $book->authors
        ->pluck('name')
        ->filter(fn ($name) => is_string($name) && trim($name) !== '')
        ->values();
@endphp

<div
    class="relative flex h-full w-full flex-col overflow-hidden bg-linear-to-br from-emerald-700 via-emerald-800 to-emerald-950 text-emerald-50 dark:from-emerald-800 dark:via-emerald-900 dark:to-emerald-950"
    dir="{{ $book->direction() }}"
    lang="{{ $book->htmlLang() }}"
>
    {{-- Shaded spine on the logical start edge. --}}
    <div class="absolute inset-y-0 start-0 w-2 bg-emerald-950/50" aria-hidden="true"></div>
    <div class="absolute inset-y-0 start-2 w-px bg-emerald-100/25" aria-hidden="true"></div>

    {{-- Thin inset rule for depth. --}}
    <div class="absolute inset-0 border border-emerald-100/20" aria-hidden="true"></div>

    <span class="sr-only">{{ $label }}</span>

    <div class="relative flex h-full w-full flex-col justify-between gap-2 p-3 ps-4 text-start" aria-hidden="true">
        @if ($title !== '')
            <p class="line-clamp-4 break-words text-sm font-semibold leading-snug text-emerald-50">{{ $title }}</p>
        @endif

        @if ($authorNames->isNotEmpty())
            <p class="line-clamp-2 break-words text-xs leading-snug text-emerald-100/80">
                {{ $authorNames->join(', ') }}
            </p>
        @endif
    </div>
</div>
