@extends('admin.layout')

@section('title', 'Calibre import — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Calibre import</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">Preview books from the OPF files under <code>storage/app/private/calibre-import/</code> and import them as published catalogue records. A <code>metadata.db</code> is not required.</p>
        </div>
    </div>

    @if ($result)
        <section class="mt-6 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="calibre-import-result">
            <h2 id="calibre-import-result" class="text-xl font-semibold">Last import result</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                {{ count($result['imported']) }} published, {{ count($result['skipped']) }} skipped, {{ count($result['failed']) }} failed.
            </p>

            @if ($result['imported'] !== [])
                <h3 class="mt-4 font-medium text-emerald-800 dark:text-emerald-200">Published</h3>
                <ul role="list" class="mt-2 list-disc space-y-1 ps-5 text-sm">
                    @foreach ($result['imported'] as $entry)
                        <li>
                            <a href="{{ route('admin.books.show', $entry['book_id']) }}" class="font-medium hover:underline">{{ $entry['title'] }}</a>
                            <span class="text-stone-500 dark:text-stone-400">({{ $entry['slug'] }})</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($result['failed'] !== [])
                <h3 class="mt-4 font-medium text-red-800 dark:text-red-200">Failed</h3>
                <ul role="list" class="mt-2 list-disc space-y-1 ps-5 text-sm text-red-800 dark:text-red-200">
                    @foreach ($result['failed'] as $entry)
                        <li>{{ $entry['title'] }}: {{ $entry['reason'] }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($result['skipped'] !== [])
                <h3 class="mt-4 font-medium text-stone-700 dark:text-stone-300">Skipped</h3>
                <ul role="list" class="mt-2 list-disc space-y-1 ps-5 text-sm text-stone-700 dark:text-stone-300">
                    @foreach ($result['skipped'] as $entry)
                        <li>{{ $entry['title'] }}: {{ $entry['reason'] }}</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if (! $preview['available'])
        <div class="mt-6 rounded-lg border border-stone-300 bg-stone-50 p-4 text-sm dark:border-stone-700 dark:bg-stone-900">
            {{ $preview['error'] }}
        </div>
    @else
        @if ($preview['truncated'])
            <div class="mt-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="status">
                Only the first {{ $preview['total'] }} books were scanned. Move the remaining export into a smaller batch to preview and import it.
            </div>
        @endif

        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900">
                <p class="text-sm text-stone-500 dark:text-stone-400">Books found</p>
                <p class="mt-1 text-2xl font-bold">{{ $preview['total'] }}</p>
            </div>
            <div class="rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900">
                <p class="text-sm text-stone-500 dark:text-stone-400">Ready to import</p>
                <p class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ $preview['ready'] }}</p>
            </div>
            <div class="rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900">
                <p class="text-sm text-stone-500 dark:text-stone-400">Skipped</p>
                <p class="mt-1 text-2xl font-bold">{{ $preview['skipped'] }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.calibre-import.import') }}" class="mt-6" data-confirm="Import and publish {{ $preview['ready'] }} ready book(s)?">
            @csrf
            <input type="hidden" name="preview_token" value="{{ $preview['token'] }}">
            @if ($preview['ready'] > 0)
                <button type="submit" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Import and publish</button>
            @endif
        </form>

        <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
            <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
                <thead class="bg-stone-50 text-left dark:bg-stone-950">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Source</th>
                        <th scope="col" class="px-4 py-3 font-medium">Title</th>
                        <th scope="col" class="px-4 py-3 font-medium">Authors</th>
                        <th scope="col" class="px-4 py-3 font-medium">Language</th>
                        <th scope="col" class="px-4 py-3 font-medium">Formats</th>
                        <th scope="col" class="px-4 py-3 font-medium">Cover</th>
                        <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                    @forelse ($preview['items'] as $item)
                        <tr>
                            <td class="px-4 py-3"><code class="text-xs">{{ $item['source'] }}</code></td>
                            <td class="px-4 py-3 font-medium">{{ $item['title'] }}</td>
                            <td class="px-4 py-3">{{ $item['authors'] !== [] ? implode(', ', $item['authors']) : '—' }}</td>
                            <td class="px-4 py-3">{{ $item['language'] ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $item['formats'] !== [] ? strtoupper(implode(', ', $item['formats'])) : '—' }}</td>
                            <td class="px-4 py-3">{{ $item['has_cover'] ? 'Yes' : 'No' }}</td>
                            <td class="px-4 py-3">
                                @if ($item['status'] === 'ready')
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">Ready</span>
                                @else
                                    <span class="rounded-full bg-stone-200 px-2 py-0.5 text-xs font-medium text-stone-800 dark:bg-stone-800 dark:text-stone-200">Skipped</span>
                                    <p class="mt-1 text-xs text-stone-600 dark:text-stone-400">{{ $item['reason'] }}</p>
                                @endif
                                @if ($item['warning'])
                                    <p class="mt-1 text-xs text-amber-800 dark:text-amber-200">{{ $item['warning'] }}</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">No books were found in the Calibre export.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endsection
