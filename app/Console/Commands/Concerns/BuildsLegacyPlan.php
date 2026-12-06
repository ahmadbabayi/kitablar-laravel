<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Services\LegacyMigration\LegacyPlan;
use App\Services\LegacyMigration\PlanBuilder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

trait BuildsLegacyPlan
{
    protected function referencePath(): string
    {
        return (string) ($this->option('reference') ?: database_path('old.sqlite'));
    }

    protected function assetSource(): string
    {
        return (string) ($this->option('asset-source') ?: dirname(base_path()).'/kitablar-new/data/books');
    }

    protected function localDiskRoot(): string
    {
        return Storage::disk('local')->path('');
    }

    protected function makePlan(): LegacyPlan
    {
        return (new PlanBuilder(
            referencePath: $this->referencePath(),
            assetSourceRoot: $this->assetSource(),
            localDiskRoot: $this->localDiskRoot(),
        ))->build();
    }

    protected function assertExpectedReferenceHash(LegacyPlan $plan): void
    {
        $expected = $this->option('expected-reference-sha256');

        if ($expected === null || $expected === '') {
            return;
        }

        if (! hash_equals((string) $expected, $plan->referenceSha256)) {
            throw new RuntimeException('Reference database SHA-256 does not match the expected value.');
        }
    }

    protected function printPlanSummary(LegacyPlan $plan, bool $json): void
    {
        $summary = $plan->summary();

        if ($json) {
            $this->line((string) json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return;
        }

        $this->info('Legacy migration plan');
        $this->line('Reference: '.$summary['reference_path']);
        $this->line('Reference SHA-256: '.$summary['reference_sha256']);
        $this->line('Asset source: '.$summary['asset_source_root']);
        $this->line('Local disk root: '.$summary['local_disk_root']);
        $this->newLine();

        $this->table(['Table', 'Rows'], collect($summary['counts'])->map(
            static fn (int $count, string $table): array => [$table, $count]
        )->values()->all());

        $this->table(['Asset kind', 'Files'], [
            ['book files', $summary['assets']['book_files']],
            ['covers', $summary['assets']['covers']],
            ['thumbnails', $summary['assets']['thumbnails']],
            ['total', $summary['assets']['total']],
        ]);

        if ($summary['exceptions'] !== []) {
            $this->warn('Exceptions:');
            $this->line((string) json_encode($summary['exceptions'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        if ($summary['warnings'] !== []) {
            $this->warn('Warnings:');
            foreach ($summary['warnings'] as $warning) {
                $this->line(' - '.$warning);
            }
        }

        if ($summary['blockers'] !== []) {
            $this->error('Blockers:');
            foreach ($summary['blockers'] as $blocker) {
                $this->line(' - '.$blocker);
            }
        }

        $this->newLine();
        $this->line($summary['ready'] ? 'Plan is ready.' : 'Plan is BLOCKED.');
    }
}
