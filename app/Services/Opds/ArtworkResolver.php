<?php

namespace App\Services\Opds;

use App\Models\Book;
use App\Services\Catalog\PrivateAssetLocator;

/**
 * Resolves the public artwork an OPDS client may fetch for a book.
 *
 * Only the book's designated cover and its reduced-size thumbnail are
 * considered, never supplementary gallery images. The files are located on
 * the private disk exactly like the web cover routes so a feed never points
 * at a missing file or leaks a storage path. OPDS 1.2 requires JPEG, PNG or
 * GIF artwork, so any other media type is reported as unavailable.
 */
class ArtworkResolver
{
    private const SUPPORTED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
    ];

    public function __construct(private readonly PrivateAssetLocator $locator)
    {
    }

    /**
     * @return array{image: ?string, thumbnail: ?string}
     */
    public function forBook(Book $book): array
    {
        $cover = $book->cover;

        if ($cover === null) {
            return ['image' => null, 'thumbnail' => null];
        }

        return [
            'image' => $this->mimeTypeFor($book, $cover->path),
            // Only the designated, actually-stored thumbnail is advertised.
            // The full cover path is never used as a fallback here.
            'thumbnail' => $this->mimeTypeFor($book, $cover->thumbnail_path),
        ];
    }

    private function mimeTypeFor(Book $book, ?string $path): ?string
    {
        $absolute = $this->locator->locate($path, 'books/legacy/'.$book->id);

        if ($absolute === null) {
            return null;
        }

        $mime = mime_content_type($absolute) ?: null;

        return in_array($mime, self::SUPPORTED_MIME_TYPES, true) ? $mime : null;
    }
}
