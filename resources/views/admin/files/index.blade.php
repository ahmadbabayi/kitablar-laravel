@extends('admin.layout')

@section('title', 'Files — Kitablar administration')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Files</h1>
            <p class="mt-1 text-stone-600 dark:text-stone-400">Book files, covers, gallery images and thumbnails stored privately.</p>
        </div>
        <a href="{{ route('admin.files.create') }}" class="inline-flex items-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Upload file</a>
    </div>

    <form method="GET" action="{{ route('admin.files.index') }}" class="mt-6 flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-4 sm:flex-row sm:items-end dark:border-stone-800 dark:bg-stone-900">
        <div>
            <label for="file-book" class="block text-sm font-medium">Book</label>
            <select id="file-book" name="book_id" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                <option value="">All books</option>
                @foreach ($books as $book)
                    <option value="{{ $book->id }}" @selected($bookId === $book->id)>{{ $book->title }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="file-type" class="block text-sm font-medium">Type</label>
            <select id="file-type" name="type" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                @foreach (['all' => 'All types', 'file' => 'Book file', 'cover' => 'Cover', 'gallery' => 'Gallery image', 'thumbnail' => 'Thumbnail'] as $value => $label)
                    <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="file-format" class="block text-sm font-medium">Format</label>
            <select id="file-format" name="format" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                <option value="">All formats</option>
                @foreach ($formats as $option)
                    <option value="{{ $option }}" @selected($format === $option)>{{ strtoupper($option) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Filter</button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-xl border border-stone-200 bg-white shadow-sm dark:border-stone-800 dark:bg-stone-900">
        <table class="min-w-full divide-y divide-stone-200 text-sm dark:divide-stone-800">
            <thead class="bg-stone-50 text-left dark:bg-stone-950">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">File</th>
                    <th scope="col" class="px-4 py-3 font-medium">Book</th>
                    <th scope="col" class="px-4 py-3 font-medium">Type</th>
                    <th scope="col" class="px-4 py-3 font-medium">Format</th>
                    <th scope="col" class="px-4 py-3 font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200 dark:divide-stone-800">
                @forelse ($rows as $row)
                    <tr>
                        <td class="px-4 py-3 break-words">{{ $row['label'] }}</td>
                        <td class="px-4 py-3">{{ $row['book']?->title ?? '—' }}</td>
                        <td class="px-4 py-3">{{ ucfirst($row['kind']) }}</td>
                        <td class="px-4 py-3">{{ strtoupper($row['format']) }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.files.show', [$row['kind'], $row['id']]) }}" class="rounded-md border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100 dark:border-stone-700 dark:hover:bg-stone-800">Manage</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-stone-600 dark:text-stone-400">No files matched these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $rows->links() }}</div>
@endsection
