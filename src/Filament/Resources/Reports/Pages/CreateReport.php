<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas\ReportFormData;
use Ssjowowo\FilamentReportSuite\Models\Report;

class CreateReport extends CreateRecord
{
    protected static string $resource = ReportResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * The settings and the preview sit side by side, so the page uses the full width.
     */
    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /**
     * The report form is long, so its save and cancel buttons stay at the bottom of the screen.
     */
    public function areFormActionsSticky(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ReportFormData::toAttributes($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $report = new Report($data);
        $report->panel = Filament::getCurrentOrDefaultPanel()->getId();
        $report->owner()->associate(Filament::auth()->user());
        $report->save();

        return $report;
    }

    protected function getRedirectUrl(): string
    {
        return ReportResource::getUrl('run', ['record' => $this->getRecord()]);
    }
}
