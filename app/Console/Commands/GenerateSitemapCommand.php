<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Sitemap\SitemapGenerator;
use Illuminate\Console\Command;
use Throwable;

final class GenerateSitemapCommand extends Command
{
    protected $signature = 'sitemap:generate';

    protected $description = 'Write the static public/sitemap.xml from the current published catalogue';

    public function handle(SitemapGenerator $sitemap): int
    {
        try {
            $result = $sitemap->generate();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Sitemap generated: %d URLs written to %s in %d ms.',
            $result->urlCount,
            $result->path,
            $result->durationMs,
        ));

        return self::SUCCESS;
    }
}
