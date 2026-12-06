<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookFile;
use App\Services\Catalog\PrivateAssetLocator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BookMediaController extends Controller
{
    private const COVER_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/avif',
    ];

    private const DOWNLOAD_MIME_TYPES = [
        'pdf' => 'application/pdf',
        'epub' => 'application/epub+zip',
        'doc' => 'application/msword',
        'txt' => 'text/plain; charset=UTF-8',
        'html' => 'application/octet-stream',
    ];

    public function __construct(private readonly PrivateAssetLocator $locator)
    {
    }

    public function cover(string $slug): BinaryFileResponse
    {
        return $this->coverResponse($slug, false);
    }

    public function coverThumbnail(string $slug): BinaryFileResponse
    {
        return $this->coverResponse($slug, true);
    }

    public function download(string $slug, int $file): BinaryFileResponse
    {
        $book = $this->publishedBook($slug);

        $record = BookFile::query()
            ->where('book_id', $book->id)
            ->whereKey($file)
            ->firstOrFail();

        $format = strtolower($record->format);

        if (! in_array($format, BookFile::DOWNLOADABLE_FORMATS, true)) {
            abort(404);
        }

        $absolute = $this->locator->locate(
            $record->path,
            'books/legacy/'.$book->id.'/files'
        );

        if ($absolute === null) {
            abort(404);
        }

        return response()->download($absolute, $this->safeDownloadName($record, $book), [
            'Content-Type' => self::DOWNLOAD_MIME_TYPES[$format] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function coverResponse(string $slug, bool $thumbnail): BinaryFileResponse
    {
        $book = $this->publishedBook($slug);

        $cover = $book->cover;

        if ($cover === null) {
            abort(404);
        }

        $path = $thumbnail
            ? ($cover->thumbnail_path ?: $cover->path)
            : $cover->path;

        $absolute = $this->locator->locate($path, 'books/legacy/'.$book->id);

        if ($absolute === null) {
            abort(404);
        }

        $mime = mime_content_type($absolute) ?: 'application/octet-stream';

        if (! in_array($mime, self::COVER_MIME_TYPES, true)) {
            abort(404);
        }

        $response = response()->file($absolute, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }

    private function publishedBook(string $slug): Book
    {
        return Book::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();
    }

    private function safeDownloadName(BookFile $file, Book $book): string
    {
        $name = basename(str_replace('\\', '/', $file->original_name));

        $name = preg_replace('/[\x00-\x1F\x7F"\\\\\/]/u', '', $name) ?? '';

        // Drop any existing extension so the advertised extension always
        // matches the stored, allowed format.
        $name = preg_replace('/\.[^.]*$/u', '', $name) ?? '';
        $name = trim($name, " .\t\n\r\0\x0B");

        if ($name === '') {
            $name = 'book-'.$book->id;
        }

        if (mb_strlen($name) > 150) {
            $name = mb_substr($name, 0, 150);
        }

        return $name.'.'.strtolower($file->format);
    }
}
