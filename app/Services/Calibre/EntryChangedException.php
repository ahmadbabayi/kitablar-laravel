<?php

declare(strict_types=1);

namespace App\Services\Calibre;

use RuntimeException;

/**
 * Raised during confirmation when a source file no longer matches the bytes
 * approved in the preview: it is missing, unsafe, or its staged copy does not
 * hash to the signed fingerprint. The caller reports the entry as skipped and
 * requires a fresh preview; nothing is imported.
 */
final class EntryChangedException extends RuntimeException
{
}
