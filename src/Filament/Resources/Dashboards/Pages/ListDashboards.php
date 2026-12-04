<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\DashboardResource;

class ListDashboards extends ListRecords
{
    protected static string $resource = DashboardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
