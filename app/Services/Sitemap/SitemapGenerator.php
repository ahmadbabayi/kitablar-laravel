<?php

declare(strict_types=1);

namespace App\Services\Sitemap;

use App\Models\Book;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Single source of truth for the public sitemap.
 *
 * The dynamic GET /sitemap.xml controller reads {@see xml()} so there is only
 * one URL-building implementation. The admin Tools page and the
 * `sitemap:generate` command write the same XML to the static
 * public/sitemap.xml file through {@see generate()}.
 *
 * Generation is always explicit: nothing here runs on a book create, update or
 * delete, so the static file only changes when an operator asks for it.
 */
final class SitemapGenerator
{
    /**
     * Canonical public origin. The site is always served from this host, so the
     * sitemap stays on production URLs even when APP_URL points at a local
     * development address.
     */
    public const BASE_URL = 'https://kitablar.com';

    /**
     * Cache lock name shared by every generation entry point.
     */
    public const LOCK_KEY = 'sitemap-generate';

    /**
     * How long a generation may hold the lock before it is assumed dead.
     */
    private const LOCK_SECONDS = 300;

    /**
     * Absolute path of the generated static file.
     */
    public function outputPath(): string
    {
        return public_path('sitemap.xml');
    }

    /**
     * The full sitemap document produced from the current catalogue.
     */
    public function xml(): string
    {
        return $this->xmlFor($this->urls());
    }

    /**
     * Build the static public/sitemap.xml file atomically under a lock.
     *
     * The XML is first written to a temporary file in the same public
     * directory and only then renamed over the target, so a visitor never
     * reads a half-written sitemap. The previous file is preserved whenever
     * generation fails.
     *
     * @throws SitemapLockException when another generation is already running
     * @throws SitemapGenerationException when the file could not be written
     */
    public function generate(): SitemapGenerationResult
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new SitemapLockException(
                'A sitemap generation is already in progress. Wait for it to finish, then try again.'
            );
        }

        try {
            $startedAt = microtime(true);
            $urls = $this->urls();
            $xml = $this->xmlFor($urls);
            $this->writeAtomically($xml);
        } catch (Throwable $exception) {
            Log::error('Sitemap generation failed; the previous public/sitemap.xml was left unchanged.', [
                'path' => $this->outputPath(),
                'exception' => $exception,
            ]);

            throw $exception;
        } finally {
            $lock->release();
        }

        $generatedAt = Carbon::now();
        $bytes = (int) (File::size($this->outputPath()) ?: 0);

        return new SitemapGenerationResult(
            urlCount: count($urls),
            path: $this->outputPath(),
            bytes: $bytes,
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            generatedAt: $generatedAt,
        );
    }

    /**
     * Current state of the static file for the Tools page. Returns null values
     * when it has not been generated yet.
     *
     * @return array{exists: bool, path: string, generated_at: ?Carbon, bytes: ?int}
     */
    public function status(): array
    {
        $path = $this->outputPath();

        if (! File::exists($path)) {
            return [
                'exists' => false,
                'path' => $path,
                'generated_at' => null,
                'bytes' => null,
            ];
        }

        return [
            'exists' => true,
            'path' => $path,
            'generated_at' => Carbon::createFromTimestamp(File::lastModified($path)),
            'bytes' => (int) File::size($path),
        ];
    }

    /**
     * Every URL the sitemap advertises: the four static pages followed by each
     * published book, in id order.
     *
     * @return list<array{loc: string, lastmod: string}>
     */
    private function urls(): array
    {
        $generatedAt = Carbon::now()->toAtomString();

        $urls = [
            ['loc' => self::BASE_URL.'/', 'lastmod' => $generatedAt],
            ['loc' => self::BASE_URL.'/books', 'lastmod' => $generatedAt],
            ['loc' => self::BASE_URL.'/contact', 'lastmod' => $generatedAt],
            ['loc' => self::BASE_URL.'/opds-guide', 'lastmod' => $generatedAt],
        ];

        foreach (Book::query()->published()->select(['id', 'slug', 'updated_at'])->orderBy('id')->cursor() as $book) {
            $urls[] = [
                'loc' => self::BASE_URL.'/books/'.rawurlencode($book->slug),
                'lastmod' => ($book->updated_at ?? Carbon::now())->toAtomString(),
            ];
        }

        return $urls;
    }

    /**
     * @param  list<array{loc: string, lastmod: string}>  $urls
     */
    private function xmlFor(array $urls): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url>'."\n";
            $xml .= '    <loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'."\n";
            $xml .= '    <lastmod>'.htmlspecialchars($url['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>'."\n";
            $xml .= '  </url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return $xml;
    }

    /**
     * Write the whole document beside the target and swap it in with a single
     * rename, which is atomic on the same filesystem.
     */
    private function writeAtomically(string $xml): void
    {
        $path = $this->outputPath();
        $tempPath = $path.'.tmp';

        if (@file_put_contents($tempPath, $xml) === false) {
            @unlink($tempPath);

            throw new SitemapGenerationException(
                'The temporary sitemap file could not be written to '.$tempPath.'.'
            );
        }

        // tempnam-style permissions are not used here, but make the public
        // artifact readable by the web server regardless of umask.
        @chmod($tempPath, 0644);

        if (! @rename($tempPath, $path)) {
            @unlink($tempPath);

            throw new SitemapGenerationException(
                'The temporary sitemap file could not be moved into place at '.$path.'.'
            );
        }
    }
}
