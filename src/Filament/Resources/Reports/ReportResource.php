<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\CreateReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\EditReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\ListReports;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Pages\RunReport;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas\ReportForm;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Tables\ReportsTable;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReportRegistry;
use UnitEnum;

class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static ?string $slug = 'reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('filament-report-suite::reports.resource.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-report-suite::reports.resource.plural_label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentReportSuitePlugin::get()->getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(ReportForm::components());
    }

    public static function table(Table $table): Table
    {
        return ReportsTable::configure($table);
    }

    /**
     * The current panel's reports that the user owns, that are global or shared with them, and the system reports they may view.
     *
     * @return Builder<Report>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Model|null $user */
        $user = Filament::auth()->user();
        $panel = Filament::getCurrentOrDefaultPanel()->getId();

        app(SystemReportRegistry::class)->sync($panel);

        /** @var Builder<Report> $query */
        $query = parent::getEloquentQuery();

        return $query->where('panel', $panel)->visibleTo($user, $panel);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReports::route('/'),
            'create' => CreateReport::route('/create'),
            'run' => RunReport::route('/{record}'),
            'edit' => EditReport::route('/{record}/edit'),
        ];
    }
}
