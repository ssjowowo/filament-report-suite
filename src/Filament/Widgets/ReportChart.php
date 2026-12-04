<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Ssjowowo\FilamentReportSuite\Charts\ChartData;
use Ssjowowo\FilamentReportSuite\Definition\ChartDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ChartType;
use Ssjowowo\FilamentReportSuite\Filament\Widgets\Concerns\InteractsWithReport;

/**
 * The chart of a summary or pivot report.
 */
class ReportChart extends ChartWidget
{
    use InteractsWithReport;

    /**
     * Whether to show the report's name above the chart, as on dashboards.
     */
    public bool $showHeading = false;

    protected ?string $maxHeight = '360px';

    protected ?string $pollingInterval = null;

    protected function parametersUpdated(): void
    {
        $this->cachedData = null;
        $this->updateChartData();
    }

    public function getHeading(): ?string
    {
        return $this->showHeading ? $this->reportTitle() : null;
    }

    public function getDescription(): ?string
    {
        $this->reportResult();

        return $this->reportError;
    }

    protected function chart(): ?ChartDefinition
    {
        return $this->canViewReport() ? $this->record?->reportDefinition()->chart : null;
    }

    protected function getType(): string
    {
        return ($this->chart()->type ?? ChartType::Bar)->value;
    }

    protected function getData(): array
    {
        $chart = $this->chart();
        $result = $this->reportResult();

        if ($chart === null || $result === null) {
            return ['labels' => [], 'datasets' => []];
        }

        return ChartData::make($result, $chart);
    }

    protected function getOptions(): array
    {
        $chart = $this->chart();
        $datasets = count($this->getCachedData()['datasets'] ?? []);

        if ($chart?->type->isCircular()) {
            return ['plugins' => ['legend' => ['display' => true, 'position' => 'right']]];
        }

        return [
            'plugins' => ['legend' => ['display' => $datasets > 1]],
            'scales' => [
                'x' => ['stacked' => (bool) $chart?->stacked, 'grid' => ['display' => false]],
                'y' => ['stacked' => (bool) $chart?->stacked, 'beginAtZero' => true],
            ],
        ];
    }
}
