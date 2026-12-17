@extends('layouts.app')

@section('title', 'Contact — Kitablar')

@section('content')
    <div class="mx-auto max-w-3xl">
        <h1 class="text-3xl font-bold tracking-tight">Contact</h1>
        <p class="mt-2 text-stone-600 dark:text-stone-400">
            Send a message to the catalogue administrators. Messages are private and are only
            visible to authorized administrators.
        </p>

        @if ($details !== [])
            <section class="mt-6 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="contact-details-heading">
                <h2 id="contact-details-heading" class="text-lg font-semibold">Contact details</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @if (isset($details['address']))
                        <div class="flex flex-wrap gap-2">
                            <dt class="font-medium">Address</dt>
                            <dd class="text-stone-700 dark:text-stone-300">{{ $details['address'] }}</dd>
                        </div>
                    @endif
                    @if (isset($details['email']))
                        <div class="flex flex-wrap gap-2">
                            <dt class="font-medium">Email</dt>
                            <dd class="text-stone-700 dark:text-stone-300">{{ $details['email'] }}</dd>
                        </div>
                    @endif
                    @if (isset($details['phone']))
                        <div class="flex flex-wrap gap-2">
                            <dt class="font-medium">Phone</dt>
                            <dd class="text-stone-700 dark:text-stone-300">{{ $details['phone'] }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif

        @if (session('contact_status'))
            <div role="status" class="mt-6 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('contact_status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('contact.store') }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
            @csrf

            {{-- Honeypot: hidden from sight, keyboard navigation, and assistive
                 technology. Left empty by real visitors; bots tend to fill it. --}}
            <div class="hidden" aria-hidden="true">
                <label for="contact-website">Website</label>
                <input
                    id="contact-website"
                    name="website"
                    type="text"
                    tabindex="-1"
                    autocomplete="off"
                    value=""
                >
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="contact-name" class="block text-sm font-medium">Your name</label>
                    <input
                        id="contact-name"
                        name="sender_name"
                        type="text"
                        required
                        maxlength="120"
                        value="{{ old('sender_name') }}"
                        autocomplete="name"
                        dir="auto"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                    >
                    @error('sender_name')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="contact-email" class="block text-sm font-medium">Email</label>
                    <input
                        id="contact-email"
                        name="email"
                        type="email"
                        required
                        maxlength="190"
                        value="{{ old('email') }}"
                        autocomplete="email"
                        dir="ltr"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                    >
                    @error('email')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="contact-phone" class="block text-sm font-medium">Phone <span class="font-normal text-stone-500 dark:text-stone-400">(optional)</span></label>
                    <input
                        id="contact-phone"
                        name="phone"
                        type="tel"
                        maxlength="50"
                        value="{{ old('phone') }}"
                        autocomplete="tel"
                        dir="ltr"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                    >
                    @error('phone')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="contact-body" class="block text-sm font-medium">Message</label>
                    <textarea
                        id="contact-body"
                        name="body"
                        rows="8"
                        required
                        maxlength="{{ $maxMessageLength }}"
                        dir="auto"
                        class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                    >{{ old('body') }}</textarea>
                    <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">Up to {{ $maxMessageLength }} characters.</p>
                    @error('body')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @if ($captchaRequired)
                <div class="mt-5">
                    <label for="contact-captcha" class="block text-sm font-medium">Verification code</label>
                    <div class="mt-1 flex flex-wrap items-center gap-3">
                        <img
                            src="{{ $captchaUrl }}"
                            alt="Verification code"
                            width="160"
                            height="56"
                            class="block rounded border border-stone-200 bg-white dark:border-stone-700"
                        >
                        {{-- A second submit target for the same form: formnovalidate
                             lets it post even when the contact fields are incomplete. --}}
                        <button
                            type="submit"
                            formaction="{{ route('contact.captcha.reload') }}"
                            formmethod="post"
                            formnovalidate
                            class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800"
                        >
                            Reload code
                        </button>
                    </div>
                    <input
                        id="contact-captcha"
                        name="captcha_answer"
                        type="text"
                        required
                        maxlength="5"
                        size="5"
                        inputmode="numeric"
                        autocomplete="off"
                        dir="ltr"
                        aria-describedby="contact-captcha-help"
                        class="mt-2 block w-32 rounded-md border border-stone-300 bg-white px-3 py-2 text-center text-stone-900 shadow-sm focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/30 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-100"
                    >
                    <p id="contact-captcha-help" class="mt-1 text-sm text-stone-500 dark:text-stone-400">Type the five digits shown in the image.</p>
                    @error('captcha_answer')
                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            <button type="submit" class="mt-6 inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Send message
            </button>
        </form>
    </div>
@endsection
