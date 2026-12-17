@extends('admin.layout')

@section('title', $book->title.' — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">{{ $book->title }}</h1>
            <p class="mt-1 break-all text-sm text-stone-600 dark:text-stone-400">{{ $book->slug }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.books.files.index', $book->id) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Files</a>
            <a href="{{ route('admin.books.edit', $book->id) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit</a>
            @if ($book->trashed())
                <form method="POST" action="{{ route('admin.books.restore', $book->id) }}">
                    @csrf
                    <button type="submit" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Restore</button>
                </form>
            @else
                @if ($book->status === 'published')
                    <a href="{{ route('books.show', $book->slug) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">View public page</a>
                @endif
                <form method="POST" action="{{ route($book->status === 'published' ? 'admin.books.unpublish' : 'admin.books.publish', $book->id) }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $book->status === 'published' ? 'Unpublish' : 'Publish' }}</button>
                </form>
                <form method="POST" action="{{ route($book->featured ? 'admin.books.unfeature' : 'admin.books.feature', $book->id) }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $book->featured ? 'Unfeature' : 'Feature' }}</button>
                </form>
                <a href="{{ route('admin.books.delete', $book->id) }}" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
            @endif
        </div>
    </div>

    @if ($book->trashed())
        <div class="mt-6 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
            This book is deleted and is not visible on public surfaces. Restoring it makes it available again according to its status.
        </div>
    @endif

    @if ($book->isMemberSubmission())
        <div class="mt-6 rounded-lg border border-stone-300 bg-stone-50 p-4 text-sm dark:border-stone-700 dark:bg-stone-900">
            <p class="font-medium">Member submission</p>
            <p class="mt-1 text-stone-700 dark:text-stone-300">
                Submitted by {{ $book->creator?->username ?? 'unknown member' }}.
                Review status: {{ ucfirst($book->review_status) }} · revision {{ $book->revision }}.
                @if ($book->reviewed_at)
                    Reviewed {{ $book->reviewed_at->toDayDateTimeString() }}@if ($book->reviewer) by {{ $book->reviewer->username }}@endif.
                @endif
            </p>
            @if ($book->moderation_note)
                <p class="mt-2 text-stone-700 dark:text-stone-300">Reviewer note: {{ $book->moderation_note }}</p>
            @endif

            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if ($book->isRemoved())
                    <form method="POST" action="{{ route('admin.submissions.restore', $book->id) }}">
                        @csrf
                        <button type="submit" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Restore to review</button>
                    </form>
                @elseif ($book->isPendingReview())
                    <form method="POST" action="{{ route('admin.submissions.approve', $book->id) }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $book->revision }}">
                        <button type="submit" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Approve and publish</button>
                    </form>
                    <form method="POST" action="{{ route('admin.submissions.reject', $book->id) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $book->revision }}">
                        <input name="note" type="text" maxlength="2000" placeholder="Rejection note (optional)" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm dark:border-stone-700 dark:bg-stone-950">
                        <button type="submit" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Reject</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    <dl class="mt-6 grid gap-4 rounded-xl border border-stone-200 bg-white p-5 sm:grid-cols-2 dark:border-stone-800 dark:bg-stone-900">
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Status</dt><dd class="mt-1">{{ $book->trashed() ? 'Deleted' : ucfirst($book->status) }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Review status</dt><dd class="mt-1">{{ $book->isMemberSubmission() ? ucfirst($book->review_status) : 'Not a member submission' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Featured</dt><dd class="mt-1">{{ $book->featured ? 'Yes' : 'No' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Language</dt><dd class="mt-1">{{ $book->language?->label ?? '—' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">ISBN</dt><dd class="mt-1">{{ $book->isbn ?? '—' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Authors</dt><dd class="mt-1">{{ $book->authors->pluck('name')->join(', ') ?: '—' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Translators</dt><dd class="mt-1">{{ $book->translators->pluck('name')->join(', ') ?: '—' }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Description</dt><dd class="mt-1 whitespace-pre-line">{{ $book->description ?? '—' }}</dd></div>
    </dl>

    <section class="mt-8" aria-labelledby="admin-book-files">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="admin-book-files" class="text-xl font-semibold">Book files</h2>
            <a href="{{ route('admin.books.files.create', $book->id) }}" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Add file</a>
        </div>
        @if ($book->files->isEmpty())
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">No book files.</p>
        @else
            <ul role="list" class="mt-3 divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                @foreach ($book->files as $file)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <span class="min-w-0 break-words">{{ $file->original_name }} <span class="text-stone-500 dark:text-stone-400">({{ strtoupper($file->format) }})</span></span>
                        <a href="{{ route('admin.files.show', ['file', $file->id]) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Manage file</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-8" aria-labelledby="admin-book-images">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="admin-book-images" class="text-xl font-semibold">Covers and images</h2>
            <a href="{{ route('admin.books.images.create', $book->id) }}" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Add image</a>
        </div>
        @if ($book->images->isEmpty())
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">No images.</p>
        @else
            <ul role="list" class="mt-3 divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                @foreach ($book->images as $image)
                    @php($imageKind = $image->role === 'cover' ? 'cover' : 'gallery')
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                        <span class="min-w-0 flex-1 break-words">
                            @if ($imageKind === 'cover')
                                Cover
                            @else
                                {{ ucfirst($image->role) }} #{{ $image->id }}
                            @endif
                        </span>
                        <a href="{{ route('admin.files.show', [$imageKind, $image->id]) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Manage image</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-8" aria-labelledby="admin-book-telegram">
        <h2 id="admin-book-telegram" class="text-xl font-semibold">Send to Telegram</h2>
        @if ($book->status === 'published' && ! $book->trashed())
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">
                Posts the real cover, then each registered PDF or EPUB in file order, then a details message to the channel.
            </p>
            <form
                method="POST"
                action="{{ route('admin.books.telegram.send', $book->id) }}"
                class="mt-3"
                data-confirm="Send “{{ $book->title }}” to {{ $telegramChannel ?? 'the configured channel' }}? This posts to the channel immediately and cannot be undone."
            >
                @csrf
                <button type="submit" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Send to Telegram</button>
            </form>
        @else
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">Only published books can be sent to Telegram.</p>
        @endif
    </section>
@endsection
