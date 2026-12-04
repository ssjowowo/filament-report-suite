<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RunStatus: string implements HasColor, HasLabel
{
    case Running = 'running';
    case Sent = 'sent';
    case Skipped = 'skipped';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.schedules.statuses.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Sent => 'success',
            self::Skipped => 'gray',
            self::Failed => 'danger',
        };
    }
}
