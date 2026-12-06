<?php

namespace App\Services\Catalog;

use Illuminate\Support\Facades\Storage;

/**
 * Resolves a database-stored relative path to an absolute file inside the
 * private local disk, refusing anything outside the expected book directory.
 *
 * The request never supplies a filesystem path: only records loaded from the
 * database are resolved. Every path component is checked so symlinks cannot
 * be used to escape the private tree.
 */
class PrivateAssetLocator
{
    public function locate(?string $relativePath, string $expectedPrefix): ?string
    {
        if ($relativePath === null || $relativePath === '') {
            return null;
        }

        if (str_contains($relativePath, "\0")) {
            return null;
        }

        $path = str_replace('\\', '/', $relativePath);

        if (str_starts_with($path, '/')) {
            return null;
        }

        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        $prefix = trim(str_replace('\\', '/', $expectedPrefix), '/');

        if ($prefix === '' || ! str_starts_with($path, $prefix.'/')) {
            return null;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $expectedRoot = realpath($disk->path($prefix));

        if ($root === false || $expectedRoot === false) {
            return null;
        }

        if (! $this->isWithin($expectedRoot, $root)) {
            return null;
        }

        $current = $root;

        foreach ($segments as $segment) {
            $current .= DIRECTORY_SEPARATOR.$segment;

            if (is_link($current)) {
                return null;
            }

            if (! file_exists($current)) {
                return null;
            }
        }

        $real = realpath($current);

        if ($real === false || ! is_file($real)) {
            return null;
        }

        if (! $this->isWithin($real, $expectedRoot)) {
            return null;
        }

        return $real;
    }

    private function isWithin(string $path, string $root): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return $path === rtrim($root, DIRECTORY_SEPARATOR)
            || str_starts_with($path, $root);
    }
}
