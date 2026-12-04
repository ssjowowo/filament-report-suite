<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

enum ChartType: string
{
    case Bar = 'bar';
    case Line = 'line';
    case Pie = 'pie';
    case Doughnut = 'doughnut';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.charts.types.{$this->value}");
    }

    /**
     * Pie and doughnut charts show a single series.
     */
    public function isCircular(): bool
    {
        return in_array($this, [self::Pie, self::Doughnut], true);
    }
}
