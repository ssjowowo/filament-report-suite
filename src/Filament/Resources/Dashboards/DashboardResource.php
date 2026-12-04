<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\CreateDashboard;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\EditDashboard;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\ListDashboards;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages\ViewDashboard;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Schemas\DashboardForm;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Tables\DashboardsTable;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use UnitEnum;

class DashboardResource extends Resource
{
    protected static ?string $model = Dashboard::class;

    protected static ?string $slug = 'report-dashboards';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('filament-report-suite::reports.dashboards.resource.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-report-suite::reports.dashboards.resource.plural_label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentReportSuitePlugin::get()->getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return DashboardForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DashboardsTable::configure($table);
    }

    /**
     * The current panel's dashboards that the user owns, that are global, or that are shared with them.
     *
     * @return Builder<Dashboard>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Model|null $user */
        $user = Filament::auth()->user();

        /** @var Builder<Dashboard> $query */
        $query = parent::getEloquentQuery();

        return $query->where('panel', Filament::getCurrentOrDefaultPanel()->getId())->visibleTo($user);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDashboards::route('/'),
            'create' => CreateDashboard::route('/create'),
            'view' => ViewDashboard::route('/{record}'),
            'edit' => EditDashboard::route('/{record}/edit'),
        ];
    }
}
