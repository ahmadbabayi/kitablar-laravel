<?php

declare(strict_types=1);

namespace App\Services\Sitemap;

use Illuminate\Support\Carbon;

/**
 * Outcome of a successful sitemap write. It carries only facts that are safe
 * to show an administrator (or to summarise on the command line): how many
 * URLs were written, where the file lives, its size, how long generation took
 * and when it finished.
 */
final readonly class SitemapGenerationResult
{
    public function __construct(
        public int $urlCount,
        public string $path,
        public int $bytes,
        public int $durationMs,
        public Carbon $generatedAt,
    ) {
    }
}
