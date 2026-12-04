<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

enum ReportType: string
{
    /** One row per record. */
    case Table = 'table';

    /** One row per group, with aggregates such as counts and sums. */
    case Summary = 'summary';

    /** Groups as rows, the values of one more field as columns, an aggregate in each cell. */
    case Pivot = 'pivot';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.types.{$this->value}.label");
    }

    public function getDescription(): string
    {
        return __("filament-report-suite::reports.types.{$this->value}.description");
    }
}
