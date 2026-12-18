<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookFile;
use App\Services\Catalog\PrivateAssetLocator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReaderController extends Controller
{
    private const SIGNED_URL_MINUTES = 30;

    public function __construct(private readonly PrivateAssetLocator $locator)
    {
    }

    public function show(string $slug, int $file): View
    {
        [$book, $record] = $this->resolve($slug, $file);

        return view('books.reader.show', [
            'book' => $book,
            'file' => $record,
        ]);
    }

    public function frame(string $slug, int $file): Response
    {
        [$book, $record] = $this->resolve($slug, $file);

        $epubUrl = URL::temporarySignedRoute(
            'books.reader.content',
            now()->addMinutes(self::SIGNED_URL_MINUTES),
            ['slug' => $book->slug, 'file' => $record->id]
        );

        return response()
            ->view('books.reader.frame', [
                'book' => $book,
                'file' => $record,
                'epubUrl' => $epubUrl,
                'downloadUrl' => route('books.files.download', [$book->slug, $record->id]),
                'fontDataUrl' => $this->vazirmatnFontDataUrl(),
            ])
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', $this->contentSecurityPolicy())
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function content(Request $request, string $slug, int $file): BinaryFileResponse
    {
        [$book, $record, $absolute] = $this->resolve($slug, $file);

        $name = 'book-'.$book->id.'.epub';

        $response = response()->file($absolute, [
            'Content-Type' => 'application/epub+zip',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET',
            'Referrer-Policy' => 'no-referrer',
        ]);

        $response->setPrivate();

        return $response;
    }

    /**
     * @return array{0: Book, 1: BookFile, 2?: string}
     */
    private function resolve(string $slug, int $file): array
    {
        $book = Book::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $record = BookFile::query()
            ->where('book_id', $book->id)
            ->whereKey($file)
            ->firstOrFail();

        if (strtolower($record->format) !== 'epub') {
            abort(404);
        }

        $absolute = $this->locator->locate($record->path, 'books/legacy/'.$book->id.'/files');

        if ($absolute === null) {
            abort(404);
        }

        return [$book, $record, $absolute];
    }

    /**
     * Reuse the bundled, self-hosted Vazirmatn as a data: URL so the opaque-origin
     * chapter iframe can render Arabic-script text with the site's font without
     * loosening the frame's CSP or exposing new font endpoints. Returns null when
     * the asset is unavailable, in which case the reader falls back to its serif
     * stack.
     */
    private function vazirmatnFontDataUrl(): ?string
    {
        $path = resource_path('fonts/vazirmatn/Vazirmatn-Variable.woff2');

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        if ($contents === false || $contents === '') {
            return null;
        }

        return 'data:font/woff2;base64,'.base64_encode($contents);
    }

    private function contentSecurityPolicy(): string
    {
        $origin = rtrim((string) config('app.url'), '/');

        if ($origin === '') {
            $origin = rtrim(url('/'), '/');
        }

        return implode('; ', [
            "default-src 'none'",
            "script-src 'self' ".$origin,
            "style-src 'unsafe-inline' ".$origin,
            "img-src data: blob:",
            "font-src data: blob:",
            "media-src data: blob:",
            "connect-src ".$origin,
            "frame-src *",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'none'",
        ]);
    }
}
