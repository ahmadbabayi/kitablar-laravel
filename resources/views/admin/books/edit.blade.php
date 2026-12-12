@extends('admin.layout')

@section('title', 'Edit '.$book->title.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Edit book</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $book->title }}</p>

    <form method="POST" action="{{ route('admin.books.update', $book->id) }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @method('PUT')
        @include('admin.books.partials.form', ['book' => $book])
    </form>
@endsection
