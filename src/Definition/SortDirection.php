<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';

    public function getLabel(): string
    {
        return match ($this) {
            self::Asc => __('filament-report-suite::reports.sorts.direction.asc'),
            self::Desc => __('filament-report-suite::reports.sorts.direction.desc'),
        };
    }
}
