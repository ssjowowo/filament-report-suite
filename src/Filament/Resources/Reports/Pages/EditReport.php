<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas\ReportFormData;
use Ssjowowo\FilamentReportSuite\Models\Report;

/**
 * @property Report $record
 */
class EditReport extends EditRecord
{
    protected static string $resource = ReportResource::class;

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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')
                ->label(__('filament-report-suite::reports.actions.run'))
                ->icon(Heroicon::OutlinedPlay)
                ->color('gray')
                ->url(fn (): string => ReportResource::getUrl('run', ['record' => $this->record])),
            ShareAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ReportFormData::fromReport($this->record);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ReportFormData::toAttributes($data);
    }

    protected function getRedirectUrl(): string
    {
        return ReportResource::getUrl('run', ['record' => $this->record]);
    }
}
