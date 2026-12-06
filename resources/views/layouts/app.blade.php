<!DOCTYPE html>
<html lang="{{ $htmlLang ?? 'en' }}" dir="{{ $direction ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', 'Kitablar')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-50 text-stone-900 antialiased dark:bg-stone-950 dark:text-stone-100">
    <a href="#main" class="skip-link">Skip to content</a>

    <header class="border-b border-stone-200 bg-white/90 dark:border-stone-800 dark:bg-stone-900/90">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <a href="{{ route('books.index') }}" class="text-lg font-semibold tracking-tight">
                Kitablar
            </a>
            <span class="text-sm text-stone-500 dark:text-stone-400">Local catalogue</span>
        </div>
    </header>

    <main id="main" class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        @yield('content')
    </main>

    <footer class="mx-auto max-w-6xl px-4 pb-10 text-sm text-stone-500 sm:px-6 lg:px-8 dark:text-stone-400">
        <p>Books and files are served privately from this catalogue.</p>
    </footer>
</body>
</html>
