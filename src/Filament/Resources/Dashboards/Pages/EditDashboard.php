<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\DashboardResource;

class EditDashboard extends EditRecord
{
    protected static string $resource = DashboardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            ShareAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [...$data, 'widgets' => array_values($data['widgets'] ?? [])];
    }

    protected function getRedirectUrl(): string
    {
        return DashboardResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
