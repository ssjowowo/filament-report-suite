<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\DashboardResource;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;

class CreateDashboard extends CreateRecord
{
    protected static string $resource = DashboardResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $dashboard = new Dashboard([...$data, 'widgets' => array_values($data['widgets'] ?? [])]);
        $dashboard->panel = Filament::getCurrentOrDefaultPanel()->getId();
        $dashboard->owner()->associate(Filament::auth()->user());
        $dashboard->save();

        return $dashboard;
    }

    protected function getRedirectUrl(): string
    {
        return DashboardResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
