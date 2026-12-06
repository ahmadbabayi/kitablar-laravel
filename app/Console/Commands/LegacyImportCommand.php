<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\BuildsLegacyPlan;
use App\Services\LegacyMigration\LegacyImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class LegacyImportCommand extends Command
{
    use BuildsLegacyPlan;

    protected $signature = 'legacy:import
        {--reference= : Path to the private reference SQLite database}
        {--asset-source= : Path to the read-only legacy books directory}
        {--expected-reference-sha256= : Fail if the reference database hash differs}
        {--skip-asset-verification : Do not verify the published asset tree}';

    protected $description = 'Import the approved legacy records into the application database';

    public function handle(): int
    {
        try {
            $plan = $this->makePlan();
            $this->assertExpectedReferenceHash($plan);

            if (! $plan->isReady()) {
                $this->error('Plan is blocked; records were not imported.');
                $this->printPlanSummary($plan, false);

                return self::FAILURE;
            }

            $counts = (new LegacyImporter(DB::connection(), $this->localDiskRoot()))
                ->import($plan, ! $this->option('skip-asset-verification'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Legacy records imported and verified.');
        $this->table(['Table', 'Rows'], collect($counts)->map(
            static fn (int $count, string $table): array => [$table, $count]
        )->values()->all());

        return self::SUCCESS;
    }
}
