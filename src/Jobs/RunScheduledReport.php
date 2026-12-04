<?php

namespace Ssjowowo\FilamentReportSuite\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Ssjowowo\FilamentReportSuite\Scheduling\ScheduledReportRunner;

class RunScheduledReport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $scheduleId)
    {
        $this->timeout = (int) config('filament-report-suite.scheduling.timeout', 600);

        if (filled($queue = config('filament-report-suite.scheduling.queue'))) {
            $this->onQueue((string) $queue);
        }
    }

    public function handle(ScheduledReportRunner $runner): void
    {
        $schedule = ReportSchedule::query()->find($this->scheduleId);

        if ($schedule !== null) {
            $runner->run($schedule);
        }
    }
}
