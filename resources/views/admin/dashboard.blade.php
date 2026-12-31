@extends('admin.layout')

@section('title', 'Dashboard — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Dashboard</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">Overview of the catalogue and inbox.</p>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Books', $bookCount, route('admin.books.index')],
            ['Published', $publishedCount, route('admin.books.index', ['status' => 'published'])],
            ['Drafts', $draftCount, route('admin.books.index', ['status' => 'draft'])],
            ['Featured', $featuredCount, route('admin.books.index', ['featured' => '1'])],
            ['Deleted books', $deletedBookCount, route('admin.books.index', ['status' => 'deleted'])],
            ['Users', $userCount, route('admin.users.index')],
            ['Active admins', $activeAdminCount, route('admin.users.index', ['role' => 'admin'])],
            ['Authors', $authorCount, route('admin.authors.index')],
            ['Book files', $fileCount, route('admin.files.index', ['type' => 'file'])],
            ['Images', $imageCount, route('admin.files.index', ['type' => 'cover'])],
            ['Unread messages', $unreadMessages, route('admin.messages.index', ['status' => 'unread'])],
            ['Archived messages', $archivedMessages, route('admin.messages.index', ['status' => 'archived'])],
        ] as [$label, $value, $url])
            <a href="{{ $url }}" class="rounded-xl border border-stone-200 bg-white p-4 shadow-sm hover:border-stone-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-stone-800 dark:bg-stone-900 dark:hover:border-stone-700">
                <p class="text-sm text-stone-500 dark:text-stone-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-bold">{{ $value }}</p>
            </a>
        @endforeach
    </div>
@endsection
