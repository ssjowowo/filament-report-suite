<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages;

use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;

class ListReports extends ListRecords
{
    protected static string $resource = ReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $user = Filament::auth()->user();
        $user = $user instanceof Model ? $user : null;

        return [
            'all' => Tab::make(__('filament-report-suite::reports.list.tabs.all')),
            'mine' => Tab::make(__('filament-report-suite::reports.list.tabs.mine'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('system_key')->scopes(['ownedBy' => [$user]])),
            'shared' => Tab::make(__('filament-report-suite::reports.list.tabs.shared'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('system_key')->scopes(['sharedWith' => [$user]])),
            'global' => Tab::make(__('filament-report-suite::reports.list.tabs.global'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(fn (Builder $query) => $query->whereNotNull('system_key')->orWhere('is_global', true))),
        ];
    }
}
