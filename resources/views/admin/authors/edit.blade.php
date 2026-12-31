@extends('admin.layout')

@section('title', 'Edit '.$author->name.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Edit author</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $author->name }}</p>

    <div class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
        <p class="font-medium">This is a shared name.</p>
        <p class="mt-1">Changing it updates how this person is displayed everywhere they are used, including every book they are linked to as an author or translator.</p>
        @if ($linkCount > 0)
            <p class="mt-2">
                Linked to {{ $bookCount }} {{ \Illuminate\Support\Str::plural('book', $bookCount) }}
                ({{ $linkCount }} {{ \Illuminate\Support\Str::plural('assignment', $linkCount) }}).
            </p>
        @else
            <p class="mt-2">Not linked to any book yet.</p>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.authors.update', $author->id) }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @method('PUT')
        @include('admin.authors.partials.form', ['author' => $author])
    </form>
@endsection
