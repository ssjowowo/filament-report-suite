<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

use InvalidArgumentException;

class InvalidReportDefinition extends InvalidArgumentException
{
    public static function unknownSource(string $source): self
    {
        return new self(__('filament-report-suite::reports.errors.unknown_source', ['source' => $source]));
    }

    public static function forbiddenSource(string $source): self
    {
        return new self(__('filament-report-suite::reports.errors.forbidden_source', ['source' => $source]));
    }

    public static function unknownField(string $path): self
    {
        return new self(__('filament-report-suite::reports.errors.unknown_field', ['field' => $path]));
    }

    public static function forbiddenField(string $path): self
    {
        return new self(__('filament-report-suite::reports.errors.forbidden_field', ['field' => $path]));
    }

    public static function unsupportedOperator(string $path, string $operator): self
    {
        return new self(__('filament-report-suite::reports.errors.unsupported_operator', ['field' => $path, 'operator' => $operator]));
    }

    public static function missingValue(string $path): self
    {
        return new self(__('filament-report-suite::reports.errors.missing_value', ['field' => $path]));
    }

    public static function unknownAggregate(string $function): self
    {
        return new self(__('filament-report-suite::reports.errors.unknown_aggregate', ['function' => $function]));
    }

    public static function unsupportedAggregate(string $path, string $function): self
    {
        return new self(__('filament-report-suite::reports.errors.unsupported_aggregate', ['field' => $path, 'function' => $function]));
    }

    public static function aggregateNeedsField(string $function): self
    {
        return new self(__('filament-report-suite::reports.errors.aggregate_needs_field', ['function' => $function]));
    }

    public static function noGroups(): self
    {
        return new self(__('filament-report-suite::reports.errors.no_groups'));
    }

    public static function noAggregates(): self
    {
        return new self(__('filament-report-suite::reports.errors.no_aggregates'));
    }

    public static function noPivotColumn(): self
    {
        return new self(__('filament-report-suite::reports.errors.no_pivot_column'));
    }

    public static function tooManyPivotColumns(int $max): self
    {
        return new self(__('filament-report-suite::reports.errors.too_many_pivot_columns', ['max' => $max]));
    }

    public static function unknownSortColumn(string $key): self
    {
        return new self(__('filament-report-suite::reports.errors.unknown_sort_column', ['column' => $key]));
    }

    public static function invalidCalculation(string $label, string $message): self
    {
        return new self(__('filament-report-suite::reports.errors.invalid_calculation', ['calculation' => $label, 'message' => $message]));
    }

    public static function noColumns(): self
    {
        return new self(__('filament-report-suite::reports.errors.no_columns'));
    }

    public static function unsupportedVersion(int $version): self
    {
        return new self(__('filament-report-suite::reports.errors.unsupported_version', ['version' => $version]));
    }
}
