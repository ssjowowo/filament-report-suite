<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

use Ssjowowo\FilamentReportSuite\Sources\FieldType;

enum AggregateFunction: string
{
    case Count = 'count';
    case CountDistinct = 'count_distinct';
    case Sum = 'sum';
    case Avg = 'avg';
    case Min = 'min';
    case Max = 'max';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.aggregates.{$this->value}");
    }

    /**
     * Whether the function needs a field. "Count" counts records when it has none.
     */
    public function requiresField(): bool
    {
        return $this !== self::Count;
    }

    public function supports(FieldType $type): bool
    {
        return match ($this) {
            self::Count, self::CountDistinct => true,
            self::Sum, self::Avg => $type->isNumeric(),
            self::Min, self::Max => $type !== FieldType::Boolean,
        };
    }

    public function resultType(?FieldType $fieldType): FieldType
    {
        return match ($this) {
            self::Count, self::CountDistinct => FieldType::Integer,
            self::Avg => FieldType::Decimal,
            self::Sum => $fieldType ?? FieldType::Decimal,
            self::Min, self::Max => $fieldType ?? FieldType::String,
        };
    }

    /**
     * The functions a table column's total can use.
     *
     * @return list<self>
     */
    public static function forTotals(FieldType $type): array
    {
        return array_values(array_filter(
            [self::Sum, self::Avg, self::Min, self::Max, self::Count],
            fn (self $function): bool => $function->supports($type),
        ));
    }
}
