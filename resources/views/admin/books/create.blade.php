@extends('admin.layout')

@section('title', 'New book — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">New book</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">Create a catalogue record. Files and covers are managed separately.</p>

    <form method="POST" action="{{ route('admin.books.store') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @include('admin.books.partials.form', ['book' => $book])
    </form>
@endsection
