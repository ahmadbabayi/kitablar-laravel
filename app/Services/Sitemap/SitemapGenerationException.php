<?php

declare(strict_types=1);

namespace App\Services\Sitemap;

use RuntimeException;

/**
 * Raised when the sitemap XML could not be written to the public directory.
 * The previous public/sitemap.xml is left untouched when this is thrown.
 */
final class SitemapGenerationException extends RuntimeException
{
}
