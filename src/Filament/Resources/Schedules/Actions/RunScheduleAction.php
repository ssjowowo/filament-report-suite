<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Ssjowowo\FilamentReportSuite\Jobs\RunScheduledReport;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;

/**
 * Sends a scheduled report now, in the background, without changing when it next runs.
 */
class RunScheduleAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'runNow';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-report-suite::reports.schedules.run_now'));
        $this->icon(Heroicon::OutlinedPaperAirplane);
        $this->color('gray');
        $this->requiresConfirmation();
        $this->modalDescription(__('filament-report-suite::reports.schedules.run_now_confirmation'));
        $this->visible(fn (ReportSchedule $record): bool => Gate::allows('update', $record));
        $this->action(function (ReportSchedule $record): void {
            RunScheduledReport::dispatch($record->getKey());

            Notification::make()
                ->title(__('filament-report-suite::reports.schedules.queued'))
                ->success()
                ->send();
        });
    }
}
