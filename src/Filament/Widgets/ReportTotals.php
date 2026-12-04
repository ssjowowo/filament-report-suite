<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\Concerns\InteractsWithReport;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;

/**
 * A report's totals as stats, for dashboards: its values' totals, or its row count when it has none.
 */
class ReportTotals extends StatsOverviewWidget
{
    use InteractsWithReport;

    protected ?string $pollingInterval = null;

    protected function parametersUpdated(): void
    {
        $this->cachedStats = null;
    }

    protected function getHeading(): ?string
    {
        return $this->reportTitle();
    }

    protected function getDescription(): ?string
    {
        $this->reportResult();

        return $this->reportError;
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $result = $this->reportResult();

        if ($result === null) {
            return [];
        }

        $totals = $result->totals() ?? [];
        $stats = [];

        foreach ($result->columns() as $column) {
            if (! $column->isNumeric() || ! array_key_exists($column->alias, $totals) || str_starts_with($column->alias, 'g_')) {
                continue;
            }

            $stats[] = $this->stat($column, $totals[$column->alias]);
        }

        if ($stats === []) {
            $stats[] = Stat::make(__('filament-report-suite::reports.dashboards.rows'), (string) $result->count());
        }

        return array_slice($stats, 0, 8);
    }

    protected function stat(ResultColumn $column, mixed $value): Stat
    {
        return Stat::make($column->label, $column->display($value) ?? '—')
            ->color($column->color($value)?->value);
    }

    protected function getColumns(): int
    {
        return $this->fullWidth ? 4 : 2;
    }
}
