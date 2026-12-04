<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

enum RuleColor: string
{
    case Success = 'success';
    case Warning = 'warning';
    case Danger = 'danger';
    case Info = 'info';
    case Primary = 'primary';
    case Gray = 'gray';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.colors.{$this->value}");
    }

    /**
     * The color as a hex code, for PDF exports.
     */
    public function hex(): string
    {
        return match ($this) {
            self::Success => '#15803d',
            self::Warning => '#b45309',
            self::Danger => '#b91c1c',
            self::Info => '#1d4ed8',
            self::Primary => '#d97706',
            self::Gray => '#6b7280',
        };
    }
}
