<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\CreateSchedule;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\EditSchedule;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\ListSchedules;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Pages\ViewSchedule;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\RelationManagers\RunsRelationManager;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Schemas\ScheduleForm;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Schemas\ScheduleInfolist;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Schedules\Tables\SchedulesTable;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use UnitEnum;

class ScheduleResource extends Resource
{
    protected static ?string $model = ReportSchedule::class;

    protected static ?string $slug = 'report-schedules';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('filament-report-suite::reports.schedules.resource.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-report-suite::reports.schedules.resource.plural_label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentReportSuitePlugin::get()->getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return ScheduleForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ScheduleInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SchedulesTable::configure($table);
    }

    /**
     * The user's own schedules on the current panel.
     *
     * @return Builder<ReportSchedule>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = Filament::auth()->user();

        /** @var Builder<ReportSchedule> $query */
        $query = parent::getEloquentQuery();

        return $query
            ->where('panel', Filament::getCurrentOrDefaultPanel()->getId())
            ->scopes(['ownedBy' => [$user instanceof Model ? $user : null]]);
    }

    public static function getRelations(): array
    {
        return [
            RunsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchedules::route('/'),
            'create' => CreateSchedule::route('/create'),
            'view' => ViewSchedule::route('/{record}'),
            'edit' => EditSchedule::route('/{record}/edit'),
        ];
    }
}
