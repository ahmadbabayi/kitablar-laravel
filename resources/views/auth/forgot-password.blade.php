@extends('layouts.app')

@section('title', 'Forgot password — Kitablar')

@section('content')
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold tracking-tight">Forgot password?</h1>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            Enter the email address associated with your account and we will email
            you a link to set a new password. The link can only be used once and
            expires after
            {{ config('auth.passwords.'.config('auth.defaults.passwords').'.expire') }}
            minutes.
        </p>

        @if (session('status'))
            <div role="status" class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    required
                    autofocus
                    autocomplete="email"
                    value="{{ old('email') }}"
                    class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                >
                @error('email')
                    <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="mt-5 inline-flex w-full items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Email reset link
            </button>
        </form>

        <section aria-labelledby="forgot-password-support" class="mt-6 border-t border-stone-200 pt-5 text-sm text-stone-600 dark:border-stone-800 dark:text-stone-400">
            <h2 id="forgot-password-support" class="text-base font-semibold text-stone-900 dark:text-stone-100">Need help getting back in?</h2>
            <p class="mt-2">
                <a href="{{ route('contact.show') }}" class="font-semibold text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">Contact site support</a>
            </p>
            <p class="mt-3">
                Ask support for help if any of the following applies to you:
            </p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li>You have no email address on your account.</li>
                <li>You no longer have access to the email address.</li>
                <li>You requested a reset link and did not receive it.</li>
            </ul>
            <p class="mt-2">
                Never send your current or new password to anyone. Support will never ask for
                it, and account recovery is handled by administrators who verify your
                identity first.
            </p>
        </section>

        <p class="mt-4 text-sm text-stone-500 dark:text-stone-400">
            <a href="{{ route('login') }}" class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">Back to sign in</a>
        </p>
    </div>
@endsection
