<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFile;
use App\Models\BookImage;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\ManagedFileService;
use App\Services\Catalog\PrivateAssetLocator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FileController extends Controller
{
    private const KINDS = ['file', 'cover', 'gallery', 'thumbnail'];

    public function __construct(
        private readonly ManagedFileService $files,
        private readonly PrivateAssetLocator $locator,
        private readonly AuditLogger $audit,
    ) {
    }

    public function index(Request $request): View
    {
        $type = $request->query('type');
        $type = is_string($type) && in_array($type, [...self::KINDS, 'all'], true) ? $type : 'all';

        $bookId = $request->query('book_id');
        $bookId = is_numeric($bookId) ? (int) $bookId : null;

        $format = $request->query('format');
        $format = is_string($format) ? strtolower(trim($format)) : '';

        $rows = new Collection();

        if (in_array($type, ['all', 'file'], true)) {
            $files = BookFile::query()
                ->with('book')
                ->when($bookId !== null, fn ($query) => $query->where('book_id', $bookId))
                ->get()
                ->map(fn (BookFile $file) => [
                    'kind' => 'file',
                    'id' => $file->id,
                    'book' => $file->book,
                    'label' => $file->original_name,
                    'format' => strtolower($file->format),
                    'created_at' => $file->created_at,
                ]);

            $rows = $rows->merge($files);
        }

        if (in_array($type, ['all', 'cover', 'gallery', 'thumbnail'], true)) {
            $images = BookImage::query()
                ->with('book')
                ->when($bookId !== null, fn ($query) => $query->where('book_id', $bookId))
                ->when($type === 'cover', fn ($query) => $query->where('role', 'cover'))
                ->when($type === 'gallery', fn ($query) => $query->where('role', 'gallery'))
                ->when($type === 'thumbnail', fn ($query) => $query->whereNotNull('thumbnail_path'))
                ->get()
                ->map(function (BookImage $image) use ($type) {
                    $kind = $type === 'thumbnail' ? 'thumbnail' : $image->role;
                    $path = $kind === 'thumbnail' ? $image->thumbnail_path : $image->path;

                    return [
                        'kind' => $kind,
                        'id' => $image->id,
                        'book' => $image->book,
                        'label' => ucfirst($kind).' #'.$image->id,
                        'format' => strtolower(pathinfo((string) $path, PATHINFO_EXTENSION)),
                        'created_at' => $image->created_at,
                    ];
                });

            $rows = $rows->merge($images);
        }

        if ($format !== '') {
            $rows = $rows->filter(fn (array $row) => $row['format'] === $format)->values();
        }

        $rows = $rows
            ->sortByDesc(fn (array $row) => sprintf('%s-%010d', $row['created_at']?->format('YmdHis') ?? '00000000000000', $row['id']))
            ->values();

        $page = Paginator::resolveCurrentPage();
        $perPage = 25;

        $paginator = new LengthAwarePaginator(
            $rows->slice(($page - 1) * $perPage, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => route('admin.files.index'), 'query' => $request->query()]
        );

        return view('admin.files.index', [
            'rows' => $paginator,
            'type' => $type,
            'bookId' => $bookId,
            'format' => $format,
            'books' => Book::query()->orderBy('title')->orderBy('id')->get(),
            'formats' => array_values(array_unique([...ManagedFileService::FILE_FORMATS, 'jpg', 'png', 'gif', 'webp', 'avif'])),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.files.create', [
            'books' => Book::query()->orderBy('title')->orderBy('id')->get(),
            'images' => BookImage::query()->with('book')->orderBy('book_id')->orderBy('id')->get(),
            'selectedBookId' => is_numeric($request->query('book_id')) ? (int) $request->query('book_id') : null,
            'selectedKind' => in_array($request->query('kind'), self::KINDS, true) ? $request->query('kind') : 'file',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'kind' => ['required', Rule::in(self::KINDS)],
            'upload' => ['required', 'file'],
            'original_name' => ['nullable', 'string', 'max:255'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'image_id' => ['nullable', 'integer', 'exists:book_images,id'],
        ]);

        $book = Book::query()->findOrFail($data['book_id']);

        if ($data['kind'] === 'file') {
            $record = $this->files->storeBookFile($book, $request->file('upload'), $data['original_name'] ?? null);
            $this->audit->record('file.uploaded', $record, ['kind' => 'file', 'format' => $record->format]);

            return redirect()->route('admin.files.show', ['file', $record->id])->with('status', 'Book file uploaded.');
        }

        if ($data['kind'] === 'thumbnail') {
            $image = BookImage::query()->where('book_id', $book->id)->find($data['image_id'] ?? 0);

            if ($image === null) {
                throw ValidationException::withMessages(['image_id' => 'Choose an image belonging to this book.']);
            }

            $this->files->storeThumbnail($image, $request->file('upload'));
            $this->audit->record('file.uploaded', $image, ['kind' => 'thumbnail']);

            return redirect()->route('admin.files.show', ['thumbnail', $image->id])->with('status', 'Thumbnail uploaded.');
        }

        $record = $this->files->storeImage($book, $request->file('upload'), $data['kind'], $data['alt_text'] ?? null);
        $this->audit->record('file.uploaded', $record, ['kind' => $record->role]);

        return redirect()->route('admin.files.show', [$record->role, $record->id])->with('status', 'Image uploaded.');
    }

    public function show(string $kind, int $id): View
    {
        [$record, $model] = $this->resolve($kind, $id);

        return view('admin.files.show', [
            'kind' => $kind,
            'record' => $model,
            'book' => $record,
        ]);
    }

    public function edit(string $kind, int $id): View
    {
        [$book, $model] = $this->resolve($kind, $id);

        return view('admin.files.edit', [
            'kind' => $kind,
            'record' => $model,
            'book' => $book,
        ]);
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        [$book, $model] = $this->resolve($kind, $id);

        if ($kind === 'file') {
            $data = $request->validate([
                'original_name' => ['required', 'string', 'max:255'],
            ]);

            $model->update(['original_name' => $data['original_name'], 'updated_at' => now()]);
        } else {
            $data = $request->validate([
                'alt_text' => ['nullable', 'string', 'max:255'],
            ]);

            $model->update(['alt_text' => $data['alt_text'] ?? null]);
        }

        $this->audit->record('file.metadata_updated', $model, ['kind' => $kind]);

        return redirect()->route('admin.files.show', [$kind, $id])->with('status', 'Metadata updated.');
    }

    public function confirmDelete(string $kind, int $id): View
    {
        [$book, $model] = $this->resolve($kind, $id);

        return view('admin.files.delete', [
            'kind' => $kind,
            'record' => $model,
            'book' => $book,
        ]);
    }

    public function destroy(string $kind, int $id): RedirectResponse
    {
        [$book, $model] = $this->resolve($kind, $id);

        if ($kind === 'file') {
            $this->files->deleteBookFile($model);
        } else {
            $this->files->deleteImage($model, $kind);
        }

        $this->audit->record('file.deleted', $model, ['kind' => $kind]);

        return redirect()->route('admin.files.index')->with('status', 'File record and unreferenced bytes were removed.');
    }

    public function replace(Request $request, string $kind, int $id): RedirectResponse
    {
        [$book, $model] = $this->resolve($kind, $id);

        $request->validate(['upload' => ['required', 'file']]);

        if ($kind === 'file') {
            $this->files->replaceBookFile($model, $request->file('upload'));
        } else {
            $this->files->replaceImage($model, $request->file('upload'), $kind);
        }

        $this->audit->record('file.replaced', $model, ['kind' => $kind]);

        return redirect()->route('admin.files.show', [$kind, $id])->with('status', 'File replaced. The previous working file was removed only if unreferenced.');
    }

    public function preview(string $kind, int $id): BinaryFileResponse
    {
        [$book, $model, $absolute] = $this->resolveWithPath($kind, $id);

        if ($kind !== 'file') {
            $mime = mime_content_type($absolute) ?: 'application/octet-stream';

            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'], true)) {
                abort(404);
            }

            return response()->file($absolute, [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
            ])->setPrivate();
        }

        return $this->attachment($model, $absolute);
    }

    public function download(string $kind, int $id): BinaryFileResponse
    {
        [$book, $model, $absolute] = $this->resolveWithPath($kind, $id);

        return $this->attachment($model, $absolute);
    }

    /**
     * @return array{0: Book, 1: BookFile|BookImage}
     */
    private function resolve(string $kind, int $id): array
    {
        if (! in_array($kind, self::KINDS, true)) {
            abort(404);
        }

        if ($kind === 'file') {
            $file = BookFile::query()->with('book')->findOrFail($id);

            return [$file->book, $file];
        }

        $image = BookImage::query()->with('book')->findOrFail($id);

        if ($kind === 'cover' && $image->role !== 'cover') {
            abort(404);
        }

        if ($kind === 'gallery' && $image->role !== 'gallery') {
            abort(404);
        }

        if ($kind === 'thumbnail' && $image->thumbnail_path === null) {
            abort(404);
        }

        return [$image->book, $image];
    }

    /**
     * @return array{0: Book, 1: BookFile|BookImage, 2: string}
     */
    private function resolveWithPath(string $kind, int $id): array
    {
        [$book, $model] = $this->resolve($kind, $id);

        if ($kind === 'file') {
            $path = $model->path;
            $prefix = 'books/legacy/'.$book->id.'/files';
        } elseif ($kind === 'thumbnail') {
            $path = $model->thumbnail_path;
            $prefix = 'books/legacy/'.$book->id;
        } else {
            $path = $model->path;
            $prefix = 'books/legacy/'.$book->id;
        }

        $absolute = $this->locator->locate($path, $prefix);

        if ($absolute === null) {
            abort(404);
        }

        return [$book, $model, $absolute];
    }

    private function attachment(BookFile|BookImage $model, string $absolute): BinaryFileResponse
    {
        $format = $model instanceof BookFile ? strtolower($model->format) : strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
        $name = $model instanceof BookFile
            ? $model->original_name
            : 'image-'.$model->id.'.'.$format;

        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\\/]/u', '', $name) ?? 'file';
        $name = trim($name, " .\t\n\r\0\x0B") ?: 'file';
        $name = mb_substr($name, 0, 150);

        $mime = $model instanceof BookFile
            ? (BookFile::DOWNLOAD_MIME_TYPES[$format] ?? 'application/octet-stream')
            : 'application/octet-stream';

        return response()->download($absolute, $name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
