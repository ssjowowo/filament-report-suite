<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

enum FilterMatch: string
{
    case All = 'all';
    case Any = 'any';

    public function getLabel(): string
    {
        return match ($this) {
            self::All => __('filament-report-suite::reports.filters.match.all'),
            self::Any => __('filament-report-suite::reports.filters.match.any'),
        };
    }
}
