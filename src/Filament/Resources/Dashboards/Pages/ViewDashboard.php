<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Ssjowowo\FilamentReportSuite\Dashboards\DashboardWidget;
use Ssjowowo\FilamentReportSuite\Dashboards\WidgetDisplay;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Dashboards\DashboardResource;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportChart;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportTable;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\ReportTotals;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use Ssjowowo\FilamentReportSuite\Models\Report;

/**
 * Shows a dashboard's reports, each run with the viewer's access.
 *
 * @property Dashboard $record
 */
class ViewDashboard extends ViewRecord
{
    protected static string $resource = DashboardResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    public function getSubheading(): ?string
    {
        return $this->record->description;
    }

    protected function getHeaderActions(): array
    {
        return [
            ShareAction::make(),
            EditAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(__('filament-report-suite::reports.dashboards.no_widgets_heading'))
                ->description(__('filament-report-suite::reports.dashboards.no_widgets_description'))
                ->info()
                ->visible(fn (): bool => $this->record->dashboardWidgets() === []),
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema(fn (): array => $this->getWidgetsSchemaComponents($this->widgets())),
        ]);
    }

    /**
     * @return list<WidgetConfiguration>
     */
    protected function widgets(): array
    {
        $widgets = $this->record->dashboardWidgets();
        $reports = Report::query()
            ->where('panel', $this->record->panel)
            ->whereKey(array_map(fn (DashboardWidget $widget): int => $widget->reportId, $widgets))
            ->get()
            ->keyBy('id');

        return array_map(function (DashboardWidget $widget) use ($reports): WidgetConfiguration {
            $report = $reports->get($widget->reportId);

            $properties = [
                // Reports the viewer can't see are left out: the widget then says the report isn't available.
                'record' => $report !== null && Gate::allows('view', $report) ? $report : null,
                'fullWidth' => $widget->fullWidth,
                'title' => $widget->heading,
            ];

            return match ($widget->display) {
                WidgetDisplay::Chart => ReportChart::make([...$properties, 'showHeading' => true]),
                WidgetDisplay::Totals => ReportTotals::make($properties),
                WidgetDisplay::Table => ReportTable::make([...$properties, 'rows' => $widget->rows]),
            };
        }, $widgets);
    }
}
