<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Filament\Support\Contracts\HasLabel;

enum ConditionType: string implements HasLabel
{
    case Always = 'always';
    case RowCount = 'row_count';
    case Total = 'total';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.schedules.conditions.{$this->value}");
    }
}
