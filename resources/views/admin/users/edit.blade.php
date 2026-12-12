@extends('admin.layout')

@section('title', 'Edit '.$user->username.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Edit user</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $user->username }}</p>

    <form method="POST" action="{{ route('admin.users.update', $user->id) }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
        @method('PUT')
        @include('admin.users.partials.form', ['user' => $user])
    </form>
@endsection
