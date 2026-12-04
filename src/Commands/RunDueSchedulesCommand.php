<?php

namespace Ssjowowo\FilamentReportSuite\Commands;

use Illuminate\Console\Command;
use Ssjowowo\FilamentReportSuite\Jobs\RunScheduledReport;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduleTiming;

class RunDueSchedulesCommand extends Command
{
    protected $signature = 'report-suite:run-schedules';

    protected $description = 'Queue the scheduled reports that are due';

    public function handle(ScheduleTiming $timing): int
    {
        $queued = 0;

        ReportSchedule::query()->due()->orderBy('next_run_at')->each(function (ReportSchedule $schedule) use ($timing, &$queued): void {
            $nextRunAt = $timing->nextRunAfter($schedule, now());

            // Claim the run, so that overlapping workers don't send it twice.
            $claimed = ReportSchedule::query()
                ->whereKey($schedule->getKey())
                ->where('next_run_at', $schedule->next_run_at)
                ->update(['next_run_at' => $nextRunAt]);

            if ($claimed === 1) {
                RunScheduledReport::dispatch($schedule->getKey());
                $queued++;
            }
        });

        $this->components->info("Queued {$queued} scheduled report(s).");

        return self::SUCCESS;
    }
}
