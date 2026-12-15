@extends('layouts.app')

@section('title', 'My submissions — Kitablar')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-stone-500 dark:text-stone-400">
                    <a href="{{ route('account') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">My account</a>
                </p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">My submissions</h1>
                <p class="mt-1 text-stone-600 dark:text-stone-400">
                    Submit books for review. New and edited submissions stay hidden until an administrator approves them.
                </p>
            </div>
            <a href="{{ route('account.submissions.create') }}" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">New submission</a>
        </div>

        @if (session('status'))
            <div role="status" class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        @if ($submissions->isEmpty())
            <p class="mt-6 rounded-xl border border-stone-200 bg-white p-5 text-stone-600 shadow-sm dark:border-stone-800 dark:bg-stone-900 dark:text-stone-400">
                You have not submitted any books yet.
            </p>
        @else
            <ul role="list" class="mt-6 divide-y divide-stone-200 overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                @foreach ($submissions as $submission)
                    <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-4">
                        <div class="min-w-0">
                            <p class="font-medium">{{ $submission->title }}</p>
                            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                                @if ($submission->isRemoved())
                                    <span class="rounded-full bg-stone-200 px-2 py-0.5 text-xs font-medium text-stone-800 dark:bg-stone-800 dark:text-stone-200">Removed</span>
                                @elseif ($submission->review_status === \App\Models\Book::REVIEW_APPROVED)
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">Approved</span>
                                @elseif ($submission->review_status === \App\Models\Book::REVIEW_REJECTED)
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950 dark:text-red-200">Rejected</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200">Pending review</span>
                                @endif
                                <span class="ms-2">{{ $submission->updated_at?->toDayDateTimeString() }}</span>
                            </p>
                            @if ($submission->moderation_note)
                                <p class="mt-2 text-sm text-stone-700 dark:text-stone-300">Reviewer note: {{ $submission->moderation_note }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if (! $submission->isRemoved())
                                <a href="{{ route('account.submissions.edit', $submission->id) }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit</a>
                                <form method="POST" action="{{ route('account.submissions.remove', $submission->id) }}" data-confirm="Remove this submission from public view? Its files are kept.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Remove</button>
                                </form>
                            @else
                                <span class="text-sm text-stone-500 dark:text-stone-400">An administrator can restore it for review.</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6">{{ $submissions->links() }}</div>
        @endif
    </div>

    <script>
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.getAttribute('data-confirm'))) {
                    event.preventDefault();
                }
            });
        });
    </script>
@endsection
