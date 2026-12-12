@extends('admin.layout')

@section('title', 'Messages — Kitablar administration')

@section('content')
    <h1 class="text-3xl font-bold tracking-tight">Messages</h1>
    <p class="mt-1 text-stone-600 dark:text-stone-400">Private contact submissions. Sender details and message text are restricted to administrators.</p>

    <form method="GET" action="{{ route('admin.messages.index') }}" class="mt-6 flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-4 sm:flex-row sm:items-end dark:border-stone-800 dark:bg-stone-900">
        <div class="min-w-0 flex-1">
            <label for="message-search" class="block text-sm font-medium">Search</label>
            <input id="message-search" name="q" type="search" value="{{ $search }}" dir="auto" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        </div>
        <div>
            <label for="message-status" class="block text-sm font-medium">Status</label>
            <select id="message-status" name="status" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                <option value="" @selected($status === null)>All statuses</option>
                <option value="unread" @selected($status === 'unread')>Unread</option>
                <option value="read" @selected($status === 'read')>Read</option>
                <option value="archived" @selected($status === 'archived')>Archived</option>
            </select>
        </div>
        <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Filter</button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
            <thead class="bg-stone-50 text-left dark:bg-stone-950">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Sender</th>
                    <th scope="col" class="px-4 py-3 font-medium">Email</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    <th scope="col" class="px-4 py-3 font-medium">Received</th>
                    <th scope="col" class="px-4 py-3 font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                @forelse ($messages as $message)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.messages.show', $message->id) }}" class="font-medium hover:underline">{{ $message->sender_name ?? 'Anonymous' }}</a></td>
                        <td class="px-4 py-3 break-all">{{ $message->email ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $message->status === 'unread' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : ($message->status === 'archived' ? 'bg-stone-200 text-stone-800 dark:bg-stone-800 dark:text-stone-200' : 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200') }}">{{ ucfirst($message->status) }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $message->created_at?->toDayDateTimeString() ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.messages.show', $message->id) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">No messages matched these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $messages->links() }}</div>
@endsection
