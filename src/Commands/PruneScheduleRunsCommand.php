<?php

namespace Ssjowowo\FilamentReportSuite\Commands;

use Illuminate\Console\Command;
use Ssjowowo\FilamentReportSuite\Models\ScheduleRun;

class PruneScheduleRunsCommand extends Command
{
    protected $signature = 'report-suite:prune-runs {--days= : Keep runs from this many days}';

    protected $description = 'Delete old scheduled report runs and their files';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('filament-report-suite.scheduling.retention_days', 90));

        if ($days < 1) {
            $this->components->info('Scheduled report runs are kept indefinitely.');

            return self::SUCCESS;
        }

        $deleted = 0;

        ScheduleRun::query()
            ->where('created_at', '<', now()->subDays($days))
            ->each(function (ScheduleRun $run) use (&$deleted): void {
                $run->delete();
                $deleted++;
            });

        $this->components->info("Deleted {$deleted} scheduled report run(s).");

        return self::SUCCESS;
    }
}
