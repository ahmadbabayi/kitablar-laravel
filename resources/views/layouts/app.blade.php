<!DOCTYPE html>
<html lang="{{ $htmlLang ?? 'en' }}" dir="{{ $direction ?? 'ltr' }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', 'Kitablar')</title>
    <script>
        // Apply the remembered theme before first paint so a dark visit never
        // flashes light. Dark is the default when nothing valid is stored.
        (function () {
            var preference = 'dark';
            try {
                var stored = window.localStorage.getItem('kitablar-theme');
                if (stored === 'dark' || stored === 'light' || stored === 'system') {
                    preference = stored;
                }
            } catch (error) {
                preference = 'dark';
            }
            document.documentElement.setAttribute('data-theme', preference);
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-50 text-stone-900 antialiased dark:bg-stone-950 dark:text-stone-100">
    <a href="#main" class="skip-link">Skip to content</a>

    <header class="border-b border-stone-200 bg-white/90 dark:border-stone-800 dark:bg-stone-900/90">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <a href="{{ route('home') }}" class="text-lg font-semibold tracking-tight">
                Kitablar
            </a>
            <nav aria-label="Primary" class="flex flex-wrap items-center gap-4 text-sm">
                <a href="{{ route('home') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Home</a>
                <a href="{{ route('books.index') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Catalogue</a>
                @if (Route::has('contact.show'))
                    <a href="{{ route('contact.show') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Contact</a>
                @endif
                @auth
                    <a href="{{ route('account') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">My account</a>
                    @if (auth()->user()->canAccessAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="rounded-sm font-medium text-emerald-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400">Administration</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="inline-flex">
                        @csrf
                        <button type="submit" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Log out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Log in</a>
                    <a href="{{ route('register') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Register</a>
                @endauth

                <div
                    class="inline-flex items-center gap-0.5 rounded-md border border-stone-300 p-0.5 dark:border-stone-700"
                    role="group"
                    aria-label="Theme"
                    data-theme-control
                >
                    @foreach (['dark' => 'Dark', 'light' => 'Light', 'system' => 'System'] as $value => $label)
                        <button
                            type="button"
                            data-theme-option="{{ $value }}"
                            aria-pressed="{{ $value === 'dark' ? 'true' : 'false' }}"
                            class="rounded px-2 py-1 text-xs font-medium text-stone-600 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-stone-300 dark:hover:bg-stone-800"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </nav>
        </div>
    </header>

    <main id="main" class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        @yield('content')
    </main>

    @if ($showFooter ?? true)
        <footer class="border-t border-stone-200 dark:border-stone-800">
            <div class="mx-auto max-w-6xl px-4 py-6 text-sm text-stone-500 sm:px-6 lg:px-8 dark:text-stone-400">
                <nav aria-label="Footer" class="flex flex-wrap gap-x-5 gap-y-2">
                    <a href="{{ route('about') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">About Kitablar</a>
                    @if (Route::has('contact.show'))
                        <a href="{{ route('contact.show') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Contact and support</a>
                    @endif
                    <a href="{{ route('opds.guide') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">OPDS guide</a>
                    <a href="https://t.me/kitablar" aria-label="Kitablar on Telegram" class="inline-flex items-center rounded-sm hover:underline hover:text-emerald-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:hover:text-emerald-300">
                        <img src="{{ asset('images/telegram.png') }}" alt="" width="16" height="16" class="h-4 w-4">
                    </a>
                </nav>
                <p class="mt-3">Books and files are served privately from this catalogue.</p>
            </div>
        </footer>
    @endif
</body>
</html>
