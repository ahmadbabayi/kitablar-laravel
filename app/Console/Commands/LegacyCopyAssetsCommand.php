<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\BuildsLegacyPlan;
use App\Services\LegacyMigration\AssetPublisher;
use Illuminate\Console\Command;
use Throwable;

final class LegacyCopyAssetsCommand extends Command
{
    use BuildsLegacyPlan;

    protected $signature = 'legacy:copy-assets
        {--reference= : Path to the private reference SQLite database}
        {--asset-source= : Path to the read-only legacy books directory}
        {--expected-reference-sha256= : Fail if the reference database hash differs}';

    protected $description = 'Copy and verify the approved legacy assets into the private local disk';

    public function handle(): int
    {
        try {
            $plan = $this->makePlan();
            $this->assertExpectedReferenceHash($plan);

            if (! $plan->isReady()) {
                $this->error('Plan is blocked; assets were not copied.');
                $this->printPlanSummary($plan, false);

                return self::FAILURE;
            }

            $result = (new AssetPublisher($this->localDiskRoot()))->publish($plan->assets);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Assets published atomically.');
        $this->table(['Metric', 'Value'], [
            ['files', $result['files']],
            ['bytes', $result['bytes']],
            ['destination', $result['destination']],
        ]);

        return self::SUCCESS;
    }
}
