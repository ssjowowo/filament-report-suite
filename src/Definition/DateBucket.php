<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * How date values are grouped in summaries, pivots and charts.
 */
enum DateBucket: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Quarter = 'quarter';
    case Year = 'year';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.buckets.{$this->value}");
    }

    /**
     * Formats a bucket value as returned by the database (`2026-03`, `2026-Q1`...) for display.
     */
    public function formatValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (string) $value;

        try {
            return match ($this) {
                self::Day => CarbonImmutable::parse($value)->translatedFormat('j M Y'),
                self::Month => CarbonImmutable::createFromFormat('!Y-m', $value)->translatedFormat('M Y'),
                self::Quarter => preg_replace('/^(\d{4})-Q(\d)$/', 'Q$2 $1', $value),
                self::Week, self::Year => $value,
            };
        } catch (Throwable) {
            return $value;
        }
    }
}
