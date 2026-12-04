<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\ScheduleResource;

class EditSchedule extends EditRecord
{
    protected static string $resource = ScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return ScheduleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
