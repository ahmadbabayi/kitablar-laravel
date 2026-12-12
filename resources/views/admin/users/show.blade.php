@extends('admin.layout')

@section('title', $user->username.' — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">{{ $user->username }}</h1>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">{{ $user->email ?? 'No email address' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.users.edit', $user->id) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit</a>
            @if ($user->trashed())
                <form method="POST" action="{{ route('admin.users.restore', $user->id) }}">
                    @csrf
                    <button type="submit" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Restore</button>
                </form>
            @else
                <form method="POST" action="{{ route($user->is_active ? 'admin.users.deactivate' : 'admin.users.reactivate', $user->id) }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $user->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                </form>
                <a href="{{ route('admin.users.delete', $user->id) }}" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
            @endif
        </div>
    </div>

    <dl class="mt-6 grid gap-4 rounded-xl border border-stone-200 bg-white p-5 sm:grid-cols-2 dark:border-stone-800 dark:bg-stone-900">
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Role</dt><dd class="mt-1">{{ ucfirst($user->role) }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Status</dt><dd class="mt-1">{{ $user->trashed() ? 'Deleted' : ($user->is_active ? 'Active' : 'Inactive') }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Password</dt><dd class="mt-1">{{ $user->password ? 'Set' : 'Not set' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Created</dt><dd class="mt-1">{{ $user->created_at?->toDayDateTimeString() ?? '—' }}</dd></div>
    </dl>

    @if (! $user->trashed())
        <section class="mt-8" aria-labelledby="password-heading">
            <h2 id="password-heading" class="text-xl font-semibold">Password setup and reset</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                Send a time-limited link. The user chooses their own password; no plaintext password is sent by this application.
            </p>
            <form method="POST" action="{{ route('admin.users.password', $user->id) }}" class="mt-3">
                @csrf
                <button type="submit" class="inline-flex items-center rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Send password setup or reset link</button>
            </form>
        </section>
    @endif
@endsection
