@extends('layouts.app')

@section('title', 'آموزش زبان ترکی آذربایجانی — Kitablar')

@section('content')
    <div class="max-w-3xl">
        <div lang="fa" dir="rtl">
            <h1 class="text-3xl font-bold tracking-tight">آموزش زبان ترکی آذربایجانی</h1>
            <p class="mt-3 text-stone-700 dark:text-stone-300">
                مجموعهٔ درس‌های زبان ترکی آذربایجانی، به ترتیب اصلی از قدیمی‌ترین به جدیدترین.
            </p>
        </div>

        @if ($lessons === [])
            <p lang="fa" dir="rtl" class="mt-6 text-stone-600 dark:text-stone-400">
                در حال حاضر درسی در دسترس نیست.
            </p>
        @else
            <ol role="list" lang="fa" dir="rtl" class="mt-8 space-y-3">
                @foreach ($lessons as $lesson)
                    <li>
                        <a
                            href="{{ route('lessons.show', ['lesson' => $lesson['slug']]) }}"
                            class="block rounded-lg border border-stone-200 bg-white p-4 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-800 dark:bg-stone-900 dark:hover:bg-stone-800"
                        >
                            <span class="block font-medium">{{ $lesson['title'] }}</span>
                            <span class="mt-1 block text-sm text-stone-500 dark:text-stone-400">
                                {{ \Illuminate\Support\Str::before($lesson['published_at'], 'T') }}
                            </span>
                        </a>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
@endsection
