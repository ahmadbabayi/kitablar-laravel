@extends('admin.layout')

@section('title', 'Users — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Users</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">Manage accounts, roles and access.</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">New user</a>
    </div>

    <form method="GET" action="{{ route('admin.users.index') }}" class="mt-6 flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-4 sm:flex-row sm:items-end dark:border-stone-800 dark:bg-stone-900">
        <div class="min-w-0 flex-1">
            <label for="user-search" class="block text-sm font-medium">Search</label>
            <input id="user-search" name="q" type="search" value="{{ $search }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
        </div>
        <div>
            <label for="user-role" class="block text-sm font-medium">Role</label>
            <select id="user-role" name="role" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                <option value="" @selected($role === null)>All roles</option>
                <option value="admin" @selected($role === 'admin')>Administrator</option>
                <option value="member" @selected($role === 'member')>Member</option>
            </select>
        </div>
        <div>
            <label for="user-status" class="block text-sm font-medium">Status</label>
            <select id="user-status" name="status" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                <option value="" @selected($status === null)>All active</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                <option value="deleted" @selected($status === 'deleted')>Deleted</option>
            </select>
        </div>
        <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Filter</button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
            <thead class="bg-stone-50 text-left dark:bg-stone-950">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Username</th>
                    <th scope="col" class="px-4 py-3 font-medium">Email</th>
                    <th scope="col" class="px-4 py-3 font-medium">Role</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    <th scope="col" class="px-4 py-3 font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                @forelse ($users as $user)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.users.show', $user->id) }}" class="font-medium hover:underline">{{ $user->username }}</a></td>
                        <td class="px-4 py-3 break-all">{{ $user->email ?? '—' }}</td>
                        <td class="px-4 py-3">{{ ucfirst($user->role) }}</td>
                        <td class="px-4 py-3">
                            @if ($user->trashed())
                                <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950 dark:text-red-200">Deleted</span>
                            @elseif ($user->is_active)
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">Active</span>
                            @else
                                <span class="rounded-full bg-stone-200 px-2 py-0.5 text-xs font-medium text-stone-800 dark:bg-stone-800 dark:text-stone-200">Inactive</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($user->trashed())
                                    <form method="POST" action="{{ route('admin.users.restore', $user->id) }}">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Restore</button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.users.edit', $user->id) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Edit</a>
                                    <form method="POST" action="{{ route($user->is_active ? 'admin.users.deactivate' : 'admin.users.reactivate', $user->id) }}">
                                        @csrf
                                        <button type="submit" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">{{ $user->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                    </form>
                                    <a href="{{ route('admin.users.delete', $user->id) }}" class="rounded-md border border-red-300 px-2 py-1 text-xs text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Delete</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">No users matched these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $users->links() }}</div>
@endsection
