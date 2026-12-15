<?php

namespace App\Services\Admin;

use App\Models\Book;
use App\Models\BookFile;
use App\Models\BookImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ManagedFileService
{
    public const FILE_FORMATS = ['pdf', 'epub', 'doc', 'txt', 'html'];

    public const IMAGE_FORMATS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    private const MAX_FILE_BYTES = 50 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    private const MIME_MAP = [
        'pdf' => ['application/pdf'],
        'epub' => ['application/epub+zip', 'application/zip', 'application/x-zip-compressed'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office'],
        'txt' => ['text/plain', 'text/x-php', 'application/octet-stream'],
        'html' => ['text/html', 'application/xhtml+xml', 'text/plain'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'avif' => ['image/avif'],
    ];

    /**
     * Store a book file and, optionally, run a callback in the same database
     * transaction. Callers use the callback to move the owning book back into
     * review, so the file record and the moderation state change commit (or
     * roll back) together. A rollback cannot undo the filesystem write, so the
     * stored file is deleted explicitly when the transaction fails.
     */
    public function storeBookFile(Book $book, UploadedFile $upload, ?string $originalName = null, ?callable $withinTransaction = null): BookFile
    {
        $format = $this->validateUpload($upload, self::FILE_FORMATS, self::MAX_FILE_BYTES);
        $path = $this->storeUpload($upload, 'books/legacy/'.$book->id.'/files', $format);

        try {
            return DB::transaction(function () use ($book, $upload, $path, $format, $originalName, $withinTransaction): BookFile {
                $file = BookFile::query()->create([
                    'book_id' => $book->id,
                    'original_name' => $this->safeOriginalName($originalName ?: $upload->getClientOriginalName(), $format),
                    'format' => $format,
                    'path' => $path,
                    'mime_type' => $upload->getMimeType(),
                    'size' => $upload->getSize(),
                    'download_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($withinTransaction !== null) {
                    $withinTransaction($file);
                }

                return $file;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function storeImage(Book $book, UploadedFile $upload, string $role, ?string $altText = null): BookImage
    {
        if (! in_array($role, ['cover', 'gallery'], true)) {
            throw ValidationException::withMessages(['role' => 'Choose cover or gallery.']);
        }

        if ($role === 'cover' && $book->cover()->exists()) {
            throw ValidationException::withMessages(['role' => 'This book already has a cover. Replace or delete it first.']);
        }

        $format = $this->validateUpload($upload, self::IMAGE_FORMATS, self::MAX_IMAGE_BYTES);
        $path = $this->storeUpload($upload, 'books/legacy/'.$book->id, $format);

        try {
            return DB::transaction(function () use ($book, $role, $path, $altText): BookImage {
                return BookImage::query()->create([
                    'book_id' => $book->id,
                    'role' => $role,
                    'path' => $path,
                    'thumbnail_path' => null,
                    'alt_text' => $altText,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function storeThumbnail(BookImage $image, UploadedFile $upload): void
    {
        $format = $this->validateUpload($upload, self::IMAGE_FORMATS, self::MAX_IMAGE_BYTES);
        $path = $this->storeUpload($upload, 'books/legacy/'.$image->book_id, $format);
        $old = $image->thumbnail_path;

        try {
            DB::transaction(function () use ($image, $path): void {
                $image->update(['thumbnail_path' => $path]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($old !== null && $old !== $path) {
            $this->deleteIfUnreferenced($old);
        }
    }

    public function replaceBookFile(BookFile $file, UploadedFile $upload): void
    {
        $format = $this->validateUpload($upload, self::FILE_FORMATS, self::MAX_FILE_BYTES);
        $path = $this->storeUpload($upload, 'books/legacy/'.$file->book_id.'/files', $format);
        $old = $file->path;

        try {
            DB::transaction(function () use ($file, $upload, $path, $format): void {
                $file->update([
                    'original_name' => $this->safeOriginalName($upload->getClientOriginalName(), $format),
                    'format' => $format,
                    'path' => $path,
                    'mime_type' => $upload->getMimeType(),
                    'size' => $upload->getSize(),
                    'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($old !== $path) {
            $this->deleteIfUnreferenced($old);
        }
    }

    public function replaceImage(BookImage $image, UploadedFile $upload, string $kind): void
    {
        $format = $this->validateUpload($upload, self::IMAGE_FORMATS, self::MAX_IMAGE_BYTES);
        $path = $this->storeUpload($upload, 'books/legacy/'.$image->book_id, $format);
        $column = $kind === 'thumbnail' ? 'thumbnail_path' : 'path';
        $old = $image->{$column};

        try {
            DB::transaction(function () use ($image, $column, $path): void {
                $image->update([$column => $path]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($old !== null && $old !== $path) {
            $this->deleteIfUnreferenced($old);
        }
    }

    /**
     * Delete a book file and, optionally, run a callback in the same database
     * transaction. The filesystem delete happens only after the transaction
     * commits, so a failed moderation transition leaves both the row and the
     * stored file in place.
     */
    public function deleteBookFile(BookFile $file, ?callable $withinTransaction = null): void
    {
        $path = $file->path;

        DB::transaction(function () use ($file, $withinTransaction): void {
            $file->delete();

            if ($withinTransaction !== null) {
                $withinTransaction();
            }
        });

        $this->deleteIfUnreferenced($path);
    }

    public function deleteImage(BookImage $image, string $kind): void
    {
        if ($kind === 'thumbnail') {
            $path = $image->thumbnail_path;

            DB::transaction(function () use ($image): void {
                $image->update(['thumbnail_path' => null]);
            });

            if ($path !== null) {
                $this->deleteIfUnreferenced($path);
            }

            return;
        }

        $paths = array_filter([$image->path, $image->thumbnail_path]);

        DB::transaction(function () use ($image): void {
            $image->delete();
        });

        foreach ($paths as $path) {
            $this->deleteIfUnreferenced($path);
        }
    }

    public function deleteIfUnreferenced(string $path): void
    {
        $referenced = BookFile::query()->where('path', $path)->exists()
            || BookImage::query()->where('path', $path)->orWhere('thumbnail_path', $path)->exists();

        if (! $referenced) {
            Storage::disk('local')->delete($path);
        }
    }

    public function validateUpload(UploadedFile $upload, array $allowedFormats, int $maxBytes): string
    {
        $format = strtolower($upload->getClientOriginalExtension());

        if (! in_array($format, $allowedFormats, true)) {
            throw ValidationException::withMessages([
                'upload' => 'This file type is not allowed.',
            ]);
        }

        if (! $upload->isValid() || $upload->getSize() === false || $upload->getSize() > $maxBytes) {
            throw ValidationException::withMessages([
                'upload' => 'The file is too large or could not be read.',
            ]);
        }

        $mime = $upload->getMimeType();
        $allowedMimes = self::MIME_MAP[$format] ?? [];

        if (! in_array($mime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'upload' => 'The file contents do not match the declared file type.',
            ]);
        }

        $realPath = $upload->getRealPath();

        if ($format === 'pdf' && ! str_starts_with((string) file_get_contents($realPath, false, null, 0, 5), '%PDF-')) {
            throw ValidationException::withMessages(['upload' => 'The PDF signature is invalid.']);
        }

        if ($format === 'epub' && ! $this->isValidEpub($realPath)) {
            throw ValidationException::withMessages(['upload' => 'The EPUB archive is invalid.']);
        }

        if (in_array($format, self::IMAGE_FORMATS, true) && @getimagesize($realPath) === false) {
            throw ValidationException::withMessages(['upload' => 'The image file is invalid.']);
        }

        return $format;
    }

    private function isValidEpub(string $path): bool
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            return false;
        }

        $mimetype = $zip->getFromName('mimetype');
        $hasContainer = $zip->locateName('META-INF/container.xml') !== false;
        $zip->close();

        return $mimetype === 'application/epub+zip' && $hasContainer;
    }

    private function storeUpload(UploadedFile $upload, string $directory, string $format): string
    {
        $filename = Str::uuid()->toString().'.'.$format;

        $path = $upload->storeAs($directory, $filename, 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['upload' => 'The file could not be stored.']);
        }

        return $path;
    }

    private function safeOriginalName(string $name, string $format): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\\/]/u', '', $name) ?? '';
        $name = trim($name, " .\t\n\r\0\x0B");

        if ($name === '') {
            return 'file.'.$format;
        }

        return mb_substr($name, 0, 200);
    }
}
