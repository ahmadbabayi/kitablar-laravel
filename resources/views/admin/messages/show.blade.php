@extends('admin.layout')

@section('title', 'Message — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Message #{{ $message->id }}</h1>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                {{ ucfirst($message->status) }} · {{ $message->created_at?->toDayDateTimeString() ?? 'Unknown date' }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.messages.index') }}" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Back to inbox</a>
            <a href="{{ route('admin.messages.delete', $message->id) }}" class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
        </div>
    </div>

    <dl class="mt-6 grid gap-4 rounded-xl border border-stone-200 bg-white p-5 sm:grid-cols-2 dark:border-stone-800 dark:bg-stone-900">
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Sender</dt><dd class="mt-1">{{ $message->sender_name ?? 'Anonymous' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Email</dt><dd class="mt-1 break-all">{{ $message->email ?? '—' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Phone</dt><dd class="mt-1">{{ $message->phone ?? '—' }}</dd></div>
        <div><dt class="text-sm font-medium text-stone-500 dark:text-stone-400">Read at</dt><dd class="mt-1">{{ $message->read_at?->toDayDateTimeString() ?? 'Not read' }}</dd></div>
    </dl>

    <section class="mt-6 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="message-body-heading">
        <h2 id="message-body-heading" class="text-lg font-semibold">Message</h2>
        <p class="mt-2 whitespace-pre-line break-words leading-relaxed text-stone-800 dark:text-stone-200">{{ $message->body }}</p>
    </section>

    <div class="mt-4 flex flex-wrap gap-2">
        @if ($message->status === 'unread')
            <form method="POST" action="{{ route('admin.messages.read', $message->id) }}">
                @csrf
                <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Mark read</button>
            </form>
        @elseif ($message->status === 'read')
            <form method="POST" action="{{ route('admin.messages.unread', $message->id) }}">
                @csrf
                <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Mark unread</button>
            </form>
        @endif

        @if ($message->status === 'archived')
            <form method="POST" action="{{ route('admin.messages.restore', $message->id) }}">
                @csrf
                <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Restore from archive</button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.messages.archive', $message->id) }}">
                @csrf
                <button type="submit" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Archive</button>
            </form>
        @endif
    </div>

    <section class="mt-8" aria-labelledby="message-note-heading">
        <h2 id="message-note-heading" class="text-xl font-semibold">Internal note</h2>
        <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">Notes are private to administrators and are not included in audit data.</p>
        <form method="POST" action="{{ route('admin.messages.note', $message->id) }}" class="mt-3">
            @csrf
            <label for="internal_note" class="sr-only">Internal note</label>
            <textarea id="internal_note" name="internal_note" rows="4" maxlength="5000" class="w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">{{ old('internal_note', $message->internal_note) }}</textarea>
            @error('internal_note')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
            <button type="submit" class="mt-3 inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Save note</button>
        </form>
    </section>
@endsection
