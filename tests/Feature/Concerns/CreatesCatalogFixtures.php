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

    protected function epubBytes(string $title = 'Synthetic Book', string $direction = 'ltr'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'epub');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->setCompressionName('mimetype', \ZipArchive::CM_STORE);

        $zip->addFromString('META-INF/container.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">
  <rootfiles>
    <rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/>
  </rootfiles>
</container>
XML);

        $zip->addFromString('OEBPS/content.opf', <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="book-id">
  <metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
    <dc:identifier id="book-id">urn:uuid:synthetic-book</dc:identifier>
    <dc:title>{$title}</dc:title>
    <dc:language>en</dc:language>
    <meta property="dcterms:modified">2026-01-01T00:00:00Z</meta>
  </metadata>
  <manifest>
    <item id="chapter" href="chapter.xhtml" media-type="application/xhtml+xml"/>
  </manifest>
  <spine page-progression-direction="{$direction}">
    <itemref idref="chapter"/>
  </spine>
</package>
XML);

        $zip->addFromString('OEBPS/chapter.xhtml', <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<html xmlns="http://www.w3.org/1999/xhtml">
  <head><title>{$title}</title></head>
  <body><h1>{$title}</h1><p>Synthetic reader content.</p></body>
</html>
XML);

        $zip->close();

        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
