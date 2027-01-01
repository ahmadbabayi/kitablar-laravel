<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', 'Administration — Kitablar')</title>
    @include('partials.theme-bootstrap')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-50 text-stone-900 antialiased dark:bg-stone-950 dark:text-stone-100">
    <a href="#admin-main" class="skip-link">Skip to content</a>

    <header class="border-b border-stone-200 bg-white/90 dark:border-stone-800 dark:bg-stone-900/90">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.dashboard') }}" class="text-lg font-semibold tracking-tight">Kitablar admin</a>
                <span class="text-sm text-stone-500 dark:text-stone-400">{{ auth()->user()->username }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <a href="{{ route('home') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">View site</a>
                @include('partials.theme-control')
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Sign out</button>
                </form>
            </div>
        </div>
        <nav aria-label="Administration" class="border-t border-stone-200 dark:border-stone-800">
            <div class="mx-auto flex max-w-6xl flex-wrap gap-1 px-4 py-2 text-sm sm:px-6 lg:px-8">
                @foreach ([
                    'admin.dashboard' => 'Dashboard',
                    'admin.books.index' => 'Books',
                    'admin.authors.index' => 'Authors',
                    'admin.calibre-import.index' => 'Calibre import',
                    'admin.submissions.index' => 'Submissions',
                    'admin.users.index' => 'Users',
                    'admin.files.index' => 'Files',
                    'admin.messages.index' => 'Messages',
                    'admin.tools.index' => 'Tools',
                ] as $routeName => $label)
                    <a
                        href="{{ route($routeName) }}"
                        class="rounded-md px-3 py-1.5 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:hover:bg-stone-800 {{ request()->routeIs($routeName) ? 'bg-stone-200 font-medium dark:bg-stone-800' : '' }}"
                    >
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </nav>
    </header>

    <main id="admin-main" class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div role="status" class="mb-6 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                <p class="font-medium">Please correct the following:</p>
                <ul role="list" class="mt-2 list-disc space-y-1 ps-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <script>
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.getAttribute('data-confirm'))) {
                    event.preventDefault();
                }
            });
        });
    </script>
    @stack('scripts')
</body>
</html>
