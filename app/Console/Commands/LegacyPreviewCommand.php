<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\BuildsLegacyPlan;
use Illuminate\Console\Command;
use Throwable;

final class LegacyPreviewCommand extends Command
{
    use BuildsLegacyPlan;

    protected $signature = 'legacy:preview
        {--reference= : Path to the private reference SQLite database}
        {--asset-source= : Path to the read-only legacy books directory}
        {--expected-reference-sha256= : Fail if the reference database hash differs}
        {--json : Print machine-readable JSON}';

    protected $description = 'Read-only preview of the deterministic legacy migration plan';

    public function handle(): int
    {
        try {
            $plan = $this->makePlan();
            $this->assertExpectedReferenceHash($plan);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->printPlanSummary($plan, (bool) $this->option('json'));

        return $plan->isReady() ? self::SUCCESS : self::FAILURE;
    }
}
