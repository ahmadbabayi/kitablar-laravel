@extends('admin.layout')

@section('title', 'New author — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">New author</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">
        Create a person record. A new author is listed here straight away and can be assigned to a book from the book edit form.
    </p>

    <form method="POST" action="{{ route('admin.authors.store') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @include('admin.authors.partials.form', ['author' => $author])
    </form>
@endsection
