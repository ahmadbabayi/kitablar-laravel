<?php

declare(strict_types=1);

namespace App\Services\LegacyMigration;

use RuntimeException;

/**
 * Copies a validated asset plan into a private staging directory on the
 * destination filesystem, verifies every byte, then publishes the complete
 * tree in one atomic rename.
 *
 * Publication uses renameat2(RENAME_NOREPLACE) to move the staged tree into
 * place atomically. The kernel refuses the rename if the destination already
 * exists, so an existing tree is never overwritten.
 */
final class AssetPublisher
{
    public function __construct(private readonly string $diskRoot)
    {
    }

    /**
     * @param  list<array<string, mixed>>  $assets
     * @return array{files: int, bytes: int, destination: string}
     */
    public function publish(array $assets, string $destinationRelative = 'books/legacy'): array
    {
        $root = realpath($this->diskRoot);

        if ($root === false || ! is_dir($root)) {
            throw new RuntimeException('Local disk root is not a readable directory.');
        }

        $destination = $root.'/'.$destinationRelative;

        RenameNoReplace::assertAvailable();

        if (file_exists($destination) || is_link($destination)) {
            throw new RuntimeException("Destination already exists: {$destinationRelative}");
        }

        $parent = dirname($destination);

        if (! is_dir($parent)) {
            if (! @mkdir($parent, 0700, true) && ! is_dir($parent)) {
                throw new RuntimeException('Could not create destination parent directory.');
            }
        }

        if (is_link($parent) || ! is_dir($parent)) {
            throw new RuntimeException('Destination parent is not a real directory.');
        }

        $staging = $root.'/.legacy-staging-'.bin2hex(random_bytes(8));

        if (! @mkdir($staging, 0700)) {
            throw new RuntimeException('Could not create private staging directory.');
        }

        $published = false;
        $bytes = 0;
        $prefix = rtrim($destinationRelative, '/').'/';

        try {
            $this->copyAssets($assets, $staging, $prefix, $bytes);
            $this->assertExactInventory($assets, $staging, $prefix);

            RenameNoReplace::rename($staging, $destination);

            $published = true;

            return [
                'files' => count($assets),
                'bytes' => $bytes,
                'destination' => $destinationRelative,
            ];
        } finally {
            if (! $published) {
                $this->removeTree($staging);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $assets
     */
    private function copyAssets(array $assets, string $staging, string $prefix, int &$bytes): void
    {
        foreach ($assets as $asset) {
            $source = $asset['source'];
            $relative = $asset['relative'];

            if (! str_starts_with($relative, $prefix)) {
                throw new RuntimeException("Asset path is outside the destination tree: {$relative}");
            }

            $treeRelative = substr($relative, strlen($prefix));

            if (! is_file($source) || is_link($source)) {
                throw new RuntimeException("Source is not a regular file: {$relative}");
            }

            $target = $staging.'/'.$treeRelative;
            $directory = dirname($target);

            if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new RuntimeException("Could not create staging directory for {$relative}");
            }

            if (! @copy($source, $target)) {
                throw new RuntimeException("Could not copy asset: {$relative}");
            }

            @chmod($target, 0600);

            $size = filesize($target);
            $hash = hash_file('sha256', $target);

            if ($size !== $asset['size'] || $hash !== $asset['sha256']) {
                throw new RuntimeException("Copied asset failed verification: {$relative}");
            }

            $bytes += $size;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $assets
     */
    private function assertExactInventory(array $assets, string $staging, string $prefix): void
    {
        $expected = array_fill_keys(array_map(
            static fn (array $a): string => substr($a['relative'], strlen($prefix)),
            $assets
        ), true);
        $found = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($staging, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isLink() || ! $file->isFile()) {
                throw new RuntimeException('Staging contains a non-regular entry.');
            }

            $relative = substr($file->getPathname(), strlen($staging) + 1);
            $found[$relative] = true;
        }

        $missing = array_diff_key($expected, $found);
        $extra = array_diff_key($found, $expected);

        if ($missing !== [] || $extra !== []) {
            throw new RuntimeException(
                'Staging inventory mismatch: missing '.count($missing).', extra '.count($extra).'.'
            );
        }
    }

    private function removeTree(string $path): void
    {
        if (! is_dir($path) || is_link($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isLink() || $file->isFile()) {
                @unlink($file->getPathname());
            } elseif ($file->isDir()) {
                @rmdir($file->getPathname());
            }
        }

        @rmdir($path);
    }
}
