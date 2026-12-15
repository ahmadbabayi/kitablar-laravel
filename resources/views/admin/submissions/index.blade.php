@extends('admin.layout')

@section('title', 'Submissions — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Member submissions</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">
        Review member submissions. Approving publishes the exact revision shown; rejecting keeps it hidden.
    </p>

    @if ($errors->any())
        <div role="alert" class="mt-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
            <ul role="list" class="list-disc space-y-1 ps-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="mt-8" aria-labelledby="pending-submissions-heading">
        <h2 id="pending-submissions-heading" class="text-xl font-semibold">Awaiting review</h2>

        @if ($pending->isEmpty())
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">No submissions are waiting for review.</p>
        @else
            <ul role="list" class="mt-3 space-y-4">
                @foreach ($pending as $submission)
                    <li class="rounded-xl border border-stone-200 bg-white p-4 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <a href="{{ route('admin.books.show', $submission->id) }}" class="font-semibold hover:underline">{{ $submission->title }}</a>
                                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                                    Submitted by {{ $submission->creator?->username ?? 'unknown member' }}
                                    @if ($submission->submitted_at)
                                        on {{ $submission->submitted_at->toDayDateTimeString() }}
                                    @endif
                                    · revision {{ $submission->revision }}
                                </p>
                                @if ($submission->description)
                                    <p class="mt-2 line-clamp-3 text-sm text-stone-700 dark:text-stone-300">{{ $submission->description }}</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('admin.submissions.approve', $submission->id) }}">
                                    @csrf
                                    <input type="hidden" name="revision" value="{{ $submission->revision }}">
                                    <button type="submit" class="rounded-md bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800">Approve and publish</button>
                                </form>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.submissions.reject', $submission->id) }}" class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $submission->revision }}">
                            <div class="min-w-0 flex-1">
                                <label for="note-{{ $submission->id }}" class="block text-sm font-medium">Rejection note (optional)</label>
                                <input id="note-{{ $submission->id }}" name="note" type="text" maxlength="2000" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                            </div>
                            <button type="submit" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Reject</button>
                        </form>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6">{{ $pending->links() }}</div>
        @endif
    </section>

    <section class="mt-10" aria-labelledby="removed-submissions-heading">
        <h2 id="removed-submissions-heading" class="text-xl font-semibold">Removed submissions</h2>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
            Removed submissions stay hidden with their files intact. Restoring returns them to draft and the review queue.
        </p>

        @if ($removed->isEmpty())
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">No removed submissions.</p>
        @else
            <ul role="list" class="mt-3 divide-y divide-stone-200 overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                @foreach ($removed as $submission)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('admin.books.show', $submission->id) }}" class="font-medium hover:underline">{{ $submission->title }}</a>
                            <p class="text-sm text-stone-600 dark:text-stone-400">
                                {{ $submission->creator?->username ?? 'unknown member' }}
                                @if ($submission->removed_at)
                                    · removed {{ $submission->removed_at->toDayDateTimeString() }}
                                @endif
                            </p>
                        </div>
                        <form method="POST" action="{{ route('admin.submissions.restore', $submission->id) }}">
                            @csrf
                            <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Restore to review</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
