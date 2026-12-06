<?php

declare(strict_types=1);

namespace App\Services\LegacyMigration;

/**
 * Deterministic, fully-validated migration plan.
 *
 * The plan is built once from the private reference database and the legacy
 * asset tree. Preview, copy and import all consume the same plan so that the
 * three commands cannot disagree about counts, paths or mappings.
 */
final class LegacyPlan
{
    /**
     * @param  list<array<string, mixed>>  $languages
     * @param  list<array<string, mixed>>  $users
     * @param  list<array<string, mixed>>  $people
     * @param  list<array<string, mixed>>  $books
     * @param  list<array<string, mixed>>  $bookPerson
     * @param  list<array<string, mixed>>  $tags
     * @param  list<array<string, mixed>>  $bookTag
     * @param  list<array<string, mixed>>  $bookFiles
     * @param  list<array<string, mixed>>  $bookImages
     * @param  list<array<string, mixed>>  $assets
     * @param  array<string, int>  $counts
     * @param  list<array<string, mixed>>  $exceptions
     * @param  list<string>  $warnings
     * @param  list<string>  $blockers
     */
    public function __construct(
        public readonly string $referencePath,
        public readonly string $referenceSha256,
        public readonly string $assetSourceRoot,
        public readonly string $localDiskRoot,
        public readonly array $languages,
        public readonly array $users,
        public readonly array $people,
        public readonly array $books,
        public readonly array $bookPerson,
        public readonly array $tags,
        public readonly array $bookTag,
        public readonly array $bookFiles,
        public readonly array $bookImages,
        public readonly array $assets,
        public readonly array $counts,
        public readonly array $exceptions,
        public readonly array $warnings,
        public readonly array $blockers,
    ) {
    }

    public function isReady(): bool
    {
        return $this->blockers === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'reference_path' => $this->referencePath,
            'reference_sha256' => $this->referenceSha256,
            'asset_source_root' => $this->assetSourceRoot,
            'local_disk_root' => $this->localDiskRoot,
            'counts' => $this->counts,
            'assets' => [
                'book_files' => count(array_filter($this->assets, static fn (array $a): bool => $a['kind'] === 'book_file')),
                'covers' => count(array_filter($this->assets, static fn (array $a): bool => $a['kind'] === 'cover')),
                'thumbnails' => count(array_filter($this->assets, static fn (array $a): bool => $a['kind'] === 'thumbnail')),
                'total' => count($this->assets),
            ],
            'exceptions' => $this->exceptions,
            'warnings' => $this->warnings,
            'blockers' => $this->blockers,
            'ready' => $this->isReady(),
        ];
    }
}
