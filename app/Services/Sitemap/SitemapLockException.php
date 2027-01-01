<?php

declare(strict_types=1);

namespace App\Services\Sitemap;

use RuntimeException;

/**
 * Raised when another sitemap generation is already holding the lock. The
 * caller reports that a run is in progress; it is not a generation failure.
 */
final class SitemapLockException extends RuntimeException
{
}
