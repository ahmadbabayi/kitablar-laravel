@extends('admin.layout')

@section('title', 'Edit '.$book->title.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Edit book</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $book->title }}</p>

    <form method="POST" action="{{ route('admin.books.update', $book->id) }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @method('PUT')
        @include('admin.books.partials.form', ['book' => $book])
    </form>

    <div class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <h2 class="text-base font-semibold">Add a new author</h2>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            New people are created in the Authors section and then entered in the Authors field above. Existing authors are never renamed or merged by name.
        </p>
        <a href="{{ route('admin.authors.create') }}" class="mt-3 inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Manage authors</a>
    </div>
@endsection
