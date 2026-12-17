@extends('layouts.app')

@section('title', $lesson['title'].' — آموزش زبان ترکی آذربایجانی')

@section('content')
    <div class="max-w-3xl">
        <p lang="fa" dir="rtl" class="text-sm">
            <a
                href="{{ route('lessons.index') }}"
                class="rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300"
            >
                آموزش زبان ترکی آذربایجانی
            </a>
        </p>

        <header class="mt-4">
            <h1 lang="fa" dir="rtl" class="text-3xl font-bold tracking-tight">{{ $lesson['title'] }}</h1>
            <p lang="fa" dir="rtl" class="mt-2 text-sm text-stone-500 dark:text-stone-400">
                درس {{ $position }} از {{ $total }}
                <span aria-hidden="true">·</span>
                <a
                    href="{{ $lesson['source_url'] }}"
                    rel="noopener noreferrer"
                    class="rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300"
                >
                    مطلب اصلی
                </a>
            </p>
        </header>

        <article lang="fa" dir="rtl" class="lesson-content mt-8">
            {!! $lesson['html'] !!}
        </article>

        <nav
            aria-label="ناوبری درس‌ها"
            lang="fa"
            dir="rtl"
            class="mt-12 grid gap-3 border-t border-stone-200 pt-6 sm:grid-cols-2 dark:border-stone-800"
        >
            @if ($previous)
                <a
                    href="{{ route('lessons.show', ['lesson' => $previous['slug']]) }}"
                    class="rounded-lg border border-stone-200 bg-white p-4 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-800 dark:bg-stone-900 dark:hover:bg-stone-800"
                >
                    <span class="block text-xs text-stone-500 dark:text-stone-400">درس قبلی</span>
                    <span class="mt-1 block font-medium">{{ $previous['title'] }}</span>
                </a>
            @endif

            @if ($next)
                <a
                    href="{{ route('lessons.show', ['lesson' => $next['slug']]) }}"
                    class="rounded-lg border border-stone-200 bg-white p-4 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 sm:text-end dark:border-stone-800 dark:bg-stone-900 dark:hover:bg-stone-800"
                >
                    <span class="block text-xs text-stone-500 dark:text-stone-400">درس بعدی</span>
                    <span class="mt-1 block font-medium">{{ $next['title'] }}</span>
                </a>
            @endif
        </nav>

        <p lang="fa" dir="rtl" class="mt-8">
            <a
                href="{{ route('lessons.index') }}"
                class="rounded-sm text-emerald-700 underline underline-offset-2 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:text-emerald-400 dark:hover:text-emerald-300"
            >
                بازگشت به فهرست درس‌ها
            </a>
        </p>
    </div>
@endsection
