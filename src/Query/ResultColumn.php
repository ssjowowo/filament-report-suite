<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Carbon\CarbonImmutable;
use Illuminate\Support\Number;
use Ssjowowo\FilamentReportSuite\Definition\AggregateFunction;
use Ssjowowo\FilamentReportSuite\Definition\ColumnFormat;
use Ssjowowo\FilamentReportSuite\Definition\DateBucket;
use Ssjowowo\FilamentReportSuite\Definition\FormattingRule;
use Ssjowowo\FilamentReportSuite\Definition\RuleColor;
use Ssjowowo\FilamentReportSuite\Sources\Field;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;
use Throwable;

/**
 * A column of a report's results, and how its values are shown and exported.
 */
final readonly class ResultColumn
{
    /**
     * @param  string  $key  The key of the definition item the column comes from, used by formatting rules and sorting.
     * @param  Field|null  $field  The underlying column, for enum labels.
     * @param  list<FormattingRule>  $rules
     * @param  AggregateFunction|null  $total  The total shown under a table report's column.
     */
    public function __construct(
        public string $alias,
        public string $label,
        public FieldType $type,
        public string $key = '',
        public ?Field $field = null,
        public ColumnFormat $format = new ColumnFormat,
        public array $rules = [],
        public ?AggregateFunction $total = null,
        public ?DateBucket $bucket = null,
    ) {}

    /**
     * A human-readable value, for tables, previews and PDFs.
     */
    public function display(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($this->bucket !== null) {
            return $this->bucket->formatValue($value);
        }

        $text = match ($this->type) {
            FieldType::Boolean => $value ? __('filament-report-suite::reports.values.yes') : __('filament-report-suite::reports.values.no'),
            FieldType::Integer, FieldType::Decimal => is_numeric($value) ? $this->formatNumber((float) $value) : (string) $value,
            FieldType::Date => $this->formatDate($value, (string) config('filament-report-suite.formats.date', 'j M Y')),
            FieldType::DateTime => $this->formatDate($value, (string) config('filament-report-suite.formats.datetime', 'j M Y H:i')),
            FieldType::Enum => (string) ($this->field?->formatEnumValue($value) ?? $value),
            FieldType::String => (string) $value,
        };

        return ($this->format->prefix ?? '').$text.($this->format->suffix ?? '');
    }

    /**
     * A value for spreadsheets: numbers stay numbers, everything else becomes text.
     */
    public function formatForExport(mixed $value): string|int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($this->bucket !== null) {
            return $this->bucket->formatValue($value);
        }

        return match ($this->type) {
            FieldType::Boolean => $value ? __('filament-report-suite::reports.values.yes') : __('filament-report-suite::reports.values.no'),
            FieldType::Integer => is_numeric($value) ? (int) round((float) $value) : (string) $value,
            FieldType::Decimal => is_numeric($value)
                ? ($this->format->decimals === null ? (float) $value : round((float) $value, $this->format->decimals))
                : (string) $value,
            FieldType::Date => $this->formatDate($value, 'Y-m-d'),
            FieldType::DateTime => $this->formatDate($value, 'Y-m-d H:i:s'),
            FieldType::Enum => (string) ($this->field?->formatEnumValue($value) ?? $value),
            FieldType::String => (string) $value,
        };
    }

    /**
     * The color of the first formatting rule the value meets.
     */
    public function color(mixed $value): ?RuleColor
    {
        foreach ($this->rules as $rule) {
            if ($rule->matches($value)) {
                return $rule->color;
            }
        }

        return null;
    }

    public function isNumeric(): bool
    {
        return $this->bucket === null && $this->type->isNumeric();
    }

    protected function formatNumber(float $value): string
    {
        $locale = app()->getLocale();

        if ($this->format->decimals !== null) {
            return (string) Number::format($value, precision: $this->format->decimals, locale: $locale);
        }

        return (string) Number::format($value, maxPrecision: $this->type === FieldType::Integer ? 0 : 2, locale: $locale);
    }

    protected function formatDate(mixed $value, string $format): string
    {
        try {
            return CarbonImmutable::parse($value)->translatedFormat($format);
        } catch (Throwable) {
            return (string) $value;
        }
    }
}
