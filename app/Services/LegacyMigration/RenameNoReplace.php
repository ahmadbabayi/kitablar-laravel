<?php

declare(strict_types=1);

namespace App\Services\LegacyMigration;

use FFI;
use RuntimeException;
use Throwable;

/**
 * Atomic no-replace rename for Linux.
 *
 * PHP's rename() silently replaces an existing destination, so it cannot be
 * used to publish a tree without a race. renameat2(..., RENAME_NOREPLACE)
 * atomically fails with EEXIST instead of replacing anything.
 */
final class RenameNoReplace
{
    private const AT_FDCWD = -100;

    private const RENAME_NOREPLACE = 1;

    private const EEXIST = 17;

    private static ?FFI $ffi = null;

    public static function assertAvailable(): void
    {
        self::ffi();
    }

    public static function rename(string $from, string $to): void
    {
        $ffi = self::ffi();

        $result = $ffi->renameat2(self::AT_FDCWD, $from, self::AT_FDCWD, $to, self::RENAME_NOREPLACE);

        if ($result === 0) {
            return;
        }

        $errno = $ffi->__errno_location()[0];

        if ($errno === self::EEXIST) {
            throw new RuntimeException("Destination already exists; refusing to replace: {$to}");
        }

        throw new RuntimeException("Atomic no-replace rename failed (errno {$errno}): {$from} -> {$to}");
    }

    private static function ffi(): FFI
    {
        if (self::$ffi !== null) {
            return self::$ffi;
        }

        if (! extension_loaded('FFI')) {
            throw new RuntimeException('FFI is unavailable; atomic no-replace publication cannot be guaranteed.');
        }

        $declaration = <<<'C'
int renameat2(int olddirfd, const char *oldpath, int newdirfd, const char *newpath, unsigned int flags);
int *__errno_location(void);
C;

        foreach (['libc.so.6', 'libc.so'] as $library) {
            try {
                $ffi = FFI::cdef($declaration, $library);

                // Probe the symbol so a missing renameat2 fails before any copy.
                $ffi->renameat2(self::AT_FDCWD, '/nonexistent-kitablar-a', self::AT_FDCWD, '/nonexistent-kitablar-b', self::RENAME_NOREPLACE);

                self::$ffi = $ffi;

                return $ffi;
            } catch (Throwable) {
                continue;
            }
        }

        throw new RuntimeException('renameat2(RENAME_NOREPLACE) is unavailable; refusing to publish.');
    }
}
