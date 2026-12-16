<?php

declare(strict_types=1);

namespace App\Services\Calibre;

use RuntimeException;

/**
 * Raised when an OPF references a cover outside safety bounds: an absolute or
 * remote URL, a Windows path, or a path that escapes the import root. Such a
 * book is rejected rather than silently importing without a cover.
 */
final class UnsafeReferenceException extends RuntimeException
{
}
