<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ParameterFields;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;
use Ssjowowo\FilamentReportSuite\Filament\Support\VisibleReports;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;

class CreateSchedule extends CreateRecord
{
    protected static string $resource = ScheduleResource::class;

    /**
     * The report to schedule, when coming from a report's page.
     */
    #[Url]
    public ?string $report = null;

    protected function fillForm(): void
    {
        parent::fillForm();

        $report = VisibleReports::find($this->report);

        if ($report !== null) {
            $this->form->fill([
                ...$this->form->getRawState(),
                'report_id' => $report->getKey(),
                'name' => $report->displayName(),
                'parameters' => ParameterFields::defaults($report->reportDefinition()),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $schedule = new ReportSchedule($data);
        $schedule->panel = Filament::getCurrentOrDefaultPanel()->getId();
        $schedule->owner()->associate(Filament::auth()->user());
        $schedule->save();

        return $schedule;
    }

    protected function getRedirectUrl(): string
    {
        return ScheduleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
