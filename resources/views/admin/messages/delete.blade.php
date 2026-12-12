@extends('admin.layout')

@section('title', 'Delete message — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Delete message</h1>
    <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">Message #{{ $message->id }} from {{ $message->sender_name ?? 'Anonymous' }}</p>

    <div class="mt-6 rounded-xl border border-red-300 bg-red-50 p-5 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
        <p class="font-medium">This permanently deletes the message and its internal note.</p>
        <p class="mt-1">Deletion cannot be undone. Use archive instead if you want to keep the message.</p>
    </div>

    <form method="POST" action="{{ route('admin.messages.destroy', $message->id) }}" class="mt-6 flex flex-wrap gap-3" data-confirm="Permanently delete this message?">
        @csrf
        @method('DELETE')
        <button type="submit" class="inline-flex items-center rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Delete permanently</button>
        <a href="{{ route('admin.messages.show', $message->id) }}" class="inline-flex items-center rounded-md border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Cancel</a>
    </form>
@endsection
