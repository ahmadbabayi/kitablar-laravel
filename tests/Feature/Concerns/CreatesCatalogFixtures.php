<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

trait CreatesCatalogFixtures
{
    private int $catalogSequence = 0;

    protected function catalogLanguage(string $code = 'en', string $label = 'English', string $direction = 'ltr'): int
    {
        return (int) DB::table('languages')->insertGetId([
            'code' => $code,
            'label' => $label,
            'direction' => $direction,
        ]);
    }

    protected function catalogBook(array $overrides = []): int
    {
        $sequence = ++$this->catalogSequence;

        return (int) DB::table('books')->insertGetId(array_merge([
            'title' => 'Book '.$sequence,
            'slug' => 'book-'.$sequence,
            'status' => 'published',
        ], $overrides));
    }

    protected function catalogPerson(string $name = 'Person'): int
    {
        return (int) DB::table('people')->insertGetId(['name' => $name]);
    }

    protected function catalogTag(string $name = 'Tag', ?int $languageId = null): int
    {
        return (int) DB::table('tags')->insertGetId([
            'name' => $name,
            'language_id' => $languageId,
        ]);
    }

    protected function attachAuthor(int $bookId, int $personId, int $sortOrder = 0): void
    {
        DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'author',
            'sort_order' => $sortOrder,
        ]);
    }

    protected function attachTranslator(int $bookId, int $personId, int $sortOrder = 0): void
    {
        DB::table('book_person')->insert([
            'book_id' => $bookId,
            'person_id' => $personId,
            'role' => 'translator',
            'sort_order' => $sortOrder,
        ]);
    }

    protected function attachTag(int $bookId, int $tagId): void
    {
        DB::table('book_tag')->insert([
            'book_id' => $bookId,
            'tag_id' => $tagId,
        ]);
    }

    protected function catalogFile(int $bookId, string $format = 'pdf', ?string $path = null, ?string $originalName = null): int
    {
        return (int) DB::table('book_files')->insertGetId([
            'book_id' => $bookId,
            'original_name' => $originalName ?? 'book.'.$format,
            'format' => $format,
            'path' => $path ?? 'books/legacy/'.$bookId.'/files/'.(++$this->catalogSequence).'.'.$format,
            'download_count' => 0,
        ]);
    }

    protected function catalogCover(int $bookId, ?string $path = null, ?string $thumbnailPath = null): int
    {
        $now = now()->toDateTimeString();

        return (int) DB::table('book_images')->insertGetId([
            'book_id' => $bookId,
            'role' => 'cover',
            'path' => $path ?? 'books/legacy/'.$bookId.'/cover.png',
            'thumbnail_path' => $thumbnailPath ?? 'books/legacy/'.$bookId.'/coverthumb.png',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function storeAsset(string $path, string $contents): void
    {
        Storage::disk('local')->put($path, $contents);
    }

    protected function pngBytes(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z0ZkAAAAASUVORK5CYII='
        );
    }
}
