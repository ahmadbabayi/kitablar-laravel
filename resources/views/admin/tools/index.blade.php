@extends('admin.layout')

@section('title', 'Tools — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Tools</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">Maintenance utilities. Each tool runs only when you press its button.</p>

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        @foreach ($tools as $tool)
            <section class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900" aria-labelledby="tool-{{ $tool['key'] }}">
                <h2 id="tool-{{ $tool['key'] }}" class="text-xl font-semibold">{{ $tool['title'] }}</h2>
                <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">{{ $tool['description'] }}</p>

                @if ($tool['status'] !== [])
                    <dl class="mt-4 text-sm">
                        @foreach ($tool['status'] as $item)
                            <div class="flex items-baseline justify-between gap-3 py-0.5">
                                <dt class="text-stone-500 dark:text-stone-400">{{ $item['label'] }}</dt>
                                <dd class="font-medium">{{ $item['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @elseif ($tool['empty_status'] !== null)
                    <p class="mt-4 text-sm text-stone-600 dark:text-stone-400">{{ $tool['empty_status'] }}</p>
                @endif

                <form method="POST" action="{{ $tool['action'] }}" class="mt-4">
                    @csrf
                    <button type="submit" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">{{ $tool['button'] }}</button>
                </form>
            </section>
        @endforeach
    </div>
@endsection
