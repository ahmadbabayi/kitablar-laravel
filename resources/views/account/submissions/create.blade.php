@extends('layouts.app')

@section('title', 'New submission — Kitablar')

@section('content')
    <div class="mx-auto max-w-2xl">
        <p class="text-sm font-medium text-stone-500 dark:text-stone-400">
            <a href="{{ route('account.submissions.index') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">My submissions</a>
        </p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">New submission</h1>
        <p class="mt-1 text-stone-600 dark:text-stone-400">
            Describe the book. It stays private and pending until an administrator reviews it.
        </p>

        <form method="POST" action="{{ route('account.submissions.store') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
            @include('account.submissions.partials.form', ['book' => $book])
        </form>
    </div>
@endsection
