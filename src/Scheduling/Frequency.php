<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Filament\Support\Contracts\HasLabel;

enum Frequency: string implements HasLabel
{
    case Hourly = 'hourly';
    case Daily = 'daily';
    case Weekdays = 'weekdays';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Custom = 'custom';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.schedules.frequencies.{$this->value}");
    }

    public function needsTime(): bool
    {
        return ! in_array($this, [self::Hourly, self::Custom], true);
    }
}
