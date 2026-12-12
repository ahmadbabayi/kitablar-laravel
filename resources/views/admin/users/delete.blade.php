@extends('admin.layout')

@section('title', 'Delete '.$user->username.' — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Delete user</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $user->username }}</p>

    <div class="mt-6 rounded-xl border border-red-300 bg-red-50 p-5 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
        <p class="font-medium">This deletion is recoverable.</p>
        <p class="mt-1">The account is hidden from active user lists and cannot sign in. Its data is retained so it can be restored.</p>
        <p class="mt-2">The last active administrator cannot be deleted. This is enforced by the server.</p>
    </div>

    <form method="POST" action="{{ route('admin.users.destroy', $user->id) }}" class="mt-6 flex flex-wrap gap-3" data-confirm="Delete this user? You can restore the account later.">
        @csrf
        @method('DELETE')
        <button type="submit" class="inline-flex items-center rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Delete user</button>
        <a href="{{ route('admin.users.show', $user->id) }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
    </form>
@endsection
