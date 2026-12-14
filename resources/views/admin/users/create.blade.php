@extends('admin.layout')

@section('title', 'New user — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">New user</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">Create an account and optionally set an initial password. Leave it blank to send a setup link instead.</p>

    <form method="POST" action="{{ route('admin.users.store') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @include('admin.users.partials.form', ['user' => $user])
    </form>
@endsection
