@extends('layouts.app')

@section('title', 'Edit submission — Kitablar')

@section('content')
    <div class="mx-auto max-w-2xl">
        <p class="text-sm font-medium text-stone-500 dark:text-stone-400">
            <a href="{{ route('account.submissions.index') }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">My submissions</a>
        </p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight">Edit submission</h1>
        <p class="mt-1 text-stone-600 dark:text-stone-400">{{ $book->title }}</p>

        @if (session('status'))
            <div role="status" class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        @error('submission')
            <div role="alert" class="mt-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                {{ $message }}
            </div>
        @enderror

        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
            Saving changes or changing files hides the book immediately and returns it to the review queue.
        </div>

        <form method="POST" action="{{ route('account.submissions.update', $book->id) }}" class="mt-6 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
            @method('PUT')
            @include('account.submissions.partials.form', ['book' => $book])
        </form>

        <section class="mt-8" aria-labelledby="submission-files-heading">
            <h2 id="submission-files-heading" class="text-xl font-semibold">Files</h2>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                PDF, EPUB, DOC, TXT or HTML up to 50 MB. Files are validated by content and stored privately.
            </p>

            @if ($book->files->isEmpty())
                <p class="mt-3 text-sm text-stone-600 dark:text-stone-400">No files uploaded yet.</p>
            @else
                <ul role="list" class="mt-3 divide-y divide-stone-200 overflow-hidden rounded-lg border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
                    @foreach ($book->files as $file)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                            <span class="min-w-0 break-words">{{ $file->original_name }} <span class="text-stone-500 dark:text-stone-400">({{ strtoupper($file->format) }})</span></span>
                            <form method="POST" action="{{ route('account.submissions.files.destroy', [$book->id, $file->id]) }}" data-confirm="Remove this file from the submission?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-md border border-red-300 px-2 py-1 text-xs text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-200 dark:hover:bg-red-950">Remove file</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('account.submissions.files.store', $book->id) }}" enctype="multipart/form-data" class="mt-4 rounded-xl border border-stone-200 bg-white p-5 shadow-sm dark:border-stone-800 dark:bg-stone-900">
                @csrf
                <div>
                    <label for="upload" class="block text-sm font-medium">Add a file</label>
                    <input id="upload" name="upload" type="file" required class="mt-1 block w-full text-sm">
                    @error('upload')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="mt-4">
                    <label for="original_name" class="block text-sm font-medium">Display name</label>
                    <input id="original_name" name="original_name" type="text" maxlength="255" value="{{ old('original_name') }}" class="mt-1 w-full rounded-md border border-stone-300 bg-white px-3 py-2 dark:border-stone-700 dark:bg-stone-950">
                    @error('original_name')<p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="mt-4 inline-flex items-center justify-center rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">Upload file</button>
            </form>
        </section>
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
