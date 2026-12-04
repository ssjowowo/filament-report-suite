<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Actions\RunScheduleAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;

class ViewSchedule extends ViewRecord
{
    protected static string $resource = ScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RunScheduleAction::make(),
            EditAction::make(),
        ];
    }
}
