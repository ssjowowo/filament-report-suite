<?php

namespace Ssjowowo\FilamentReportSuite\Dashboards;

use Filament\Support\Contracts\HasLabel;

/**
 * How a dashboard shows a report.
 */
enum WidgetDisplay: string implements HasLabel
{
    case Chart = 'chart';
    case Table = 'table';
    case Totals = 'totals';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.dashboards.displays.{$this->value}");
    }
}
