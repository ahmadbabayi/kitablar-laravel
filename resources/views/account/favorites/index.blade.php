@extends('layouts.app')

@section('title', 'Favorites — Kitablar')

@section('content')
    <div class="mx-auto max-w-2xl">
        <p class="text-sm font-medium text-stone-500 dark:text-stone-400">
            <a href="{{ route('account') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">My account</a>
        </p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Favorites</h1>
        <p class="mt-1 text-stone-600 dark:text-stone-400">Your private list of saved catalogue books.</p>

        @if (session('status'))
            <div role="status" class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        @if ($favorites->isEmpty())
            <p class="mt-6 rounded-xl border border-stone-200 bg-white p-5 text-stone-600 shadow-sm dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400">
                You have not saved any books yet. Use the favorite button on a book page.
            </p>
        @else
            <ul role="list" class="mt-6 divide-y divide-stone-200 overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                @foreach ($favorites as $favorite)
                    @php($book = $favorite->book)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-4">
                        <div class="min-w-0">
                            @if ($book !== null && $book->isPubliclyVisible())
                                <a href="{{ route('books.show', $book->slug) }}" class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">{{ $book->title }}</a>
                                @if ($book->authors->isNotEmpty())
                                    <p class="text-sm text-stone-600 dark:text-stone-400">{{ $book->authors->pluck('name')->join(', ') }}</p>
                                @endif
                            @else
                                <p class="font-medium text-stone-600 dark:text-stone-400">This book is no longer available.</p>
                                <p class="text-sm text-stone-500 dark:text-stone-400">Its details are hidden because it is not public.</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('account.favorites.destroy', $favorite->book_id) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Remove</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
