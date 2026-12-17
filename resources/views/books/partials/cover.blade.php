@php
    /** @var \App\Models\Book $book */
    $thumbnail = $thumbnail ?? true;
    $alt = $alt ?? ($book->title.' cover');
    $route = $thumbnail ? 'books.cover.thumbnail' : 'books.cover';
@endphp

<div class="relative aspect-[2/3] overflow-hidden rounded-lg border border-stone-200 bg-stone-200 dark:border-stone-700 dark:bg-stone-800">
    @if ($book->cover)
        <img
            src="{{ route($route, $book->slug) }}"
            alt="{{ $alt }}"
            loading="lazy"
            class="h-full w-full object-cover"
            onerror="this.hidden = true; this.nextElementSibling.hidden = false;"
        >
        <div hidden class="absolute inset-0">
            @include('books.partials.placeholder', ['book' => $book, 'label' => 'Cover unavailable'])
        </div>
    @else
        @include('books.partials.placeholder', ['book' => $book, 'label' => 'No cover available'])
    @endif
</div>
