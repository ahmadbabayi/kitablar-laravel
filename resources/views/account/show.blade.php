@extends('layouts.app')

@section('title', 'My account — Kitablar')

@section('content')
    <div class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-bold tracking-tight">My account</h1>
        <p class="mt-1 text-stone-600 dark:text-stone-400">Your account details.</p>

        @if (session('status'))
            <div role="status" class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        <dl class="mt-6 grid gap-4 rounded-xl border border-stone-200 bg-white p-5 shadow-sm sm:grid-cols-2 dark:border-stone-800 dark:bg-stone-900">
            <div>
                <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Username</dt>
                <dd class="mt-1">{{ $user->username }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Email</dt>
                <dd class="mt-1">{{ $user->email ?? 'No email address' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Role</dt>
                <dd class="mt-1">{{ ucfirst($user->role) }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Member since</dt>
                <dd class="mt-1">{{ $user->created_at?->toDayDateTimeString() ?? '—' }}</dd>
            </div>
        </dl>

        <section class="mt-8" aria-labelledby="account-library-heading">
            <h2 id="account-library-heading" class="text-xl font-semibold">My library</h2>
            <ul role="list" class="mt-3 divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white shadow-sm dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <span>
                        <a href="{{ route('account.submissions.index') }}" class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">My submissions</a>
                        <span class="block text-sm text-stone-600 dark:text-stone-400">Submit books and track their review status.</span>
                    </span>
                </li>
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <span>
                        <a href="{{ route('account.favorites.index') }}" class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">Favorites</a>
                        <span class="block text-sm text-stone-600 dark:text-stone-400">Books you saved from the public catalogue.</span>
                    </span>
                </li>
            </ul>
        </section>

        <section class="mt-8" aria-labelledby="change-password-heading">
            <h2 id="change-password-heading" class="text-xl font-semibold">Change password</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                Enter your current password and choose a new one of at least 8 characters.
            </p>

            <form method="POST" action="{{ route('account.password') }}" class="mt-4 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                @csrf

                <div>
                    <label for="current_password" class="block text-sm font-medium">Current password</label>
                    <input
                        id="current_password"
                        name="current_password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950"
                    >
                    @error('current_password')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-4">
                    <label for="password" class="block text-sm font-medium">New password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950"
                    >
                    @error('password')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-4">
                    <label for="password_confirmation" class="block text-sm font-medium">Confirm new password</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950"
                    >
                    @error('password_confirmation')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="mt-5 inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                    Change password
                </button>
            </form>
        </section>

        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button type="submit" class="inline-flex items-center justify-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-700 dark:hover:bg-stone-800">
                Log out
            </button>
        </form>
    </div>
@endsection
