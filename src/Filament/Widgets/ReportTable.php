<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Widgets;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\Locked;
use Ssjowowo\FilamentReportSuite\Dashboards\DashboardWidget;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Tables\ReportResultColumns;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\Concerns\InteractsWithReport;
use Ssjowowo\FilamentReportSuite\Query\ReportRow;

/**
 * The first rows of a report, for dashboards.
 */
class ReportTable extends TableWidget
{
    use InteractsWithReport;

    #[Locked]
    public int $rows = DashboardWidget::DEFAULT_ROWS;

    protected function parametersUpdated(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        $result = $this->reportResult();

        return $table
            ->heading($this->reportTitle())
            ->description($this->reportError)
            ->columns($result === null ? [] : ReportResultColumns::make($result, interactive: false))
            ->records(function () use ($result): array {
                if ($result === null) {
                    return [];
                }

                $rows = [];

                foreach ($result->rows($this->rows) as $index => $row) {
                    $rows[(string) ($row[ReportRow::KEY] ?? $index)] = $row;
                }

                return $rows;
            })
            ->paginated(false)
            ->headerActions([
                Action::make('open')
                    ->label(__('filament-report-suite::reports.dashboards.open_report'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->iconButton()
                    ->url(fn (): ?string => $this->reportUrl())
                    ->visible(fn (): bool => $this->reportUrl() !== null),
            ])
            ->emptyStateHeading(__('filament-report-suite::reports.run.empty_heading'))
            ->emptyStateDescription(null);
    }
}
