<?php

declare(strict_types=1);

namespace App\Services\Calibre;

use RuntimeException;

/**
 * Raised when an import identity is already present, either because it was
 * detected before writing or because the database rejected a concurrent
 * duplicate. The caller reports the entry as skipped, never as failed.
 */
final class DuplicateImportException extends RuntimeException
{
}
