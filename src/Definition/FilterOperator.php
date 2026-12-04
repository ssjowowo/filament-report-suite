<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

use Ssjowowo\FilamentReportSuite\Sources\FieldType;

enum FilterOperator: string
{
    case Equals = 'equals';
    case NotEquals = 'not_equals';
    case Contains = 'contains';
    case NotContains = 'not_contains';
    case StartsWith = 'starts_with';
    case EndsWith = 'ends_with';
    case GreaterThan = 'greater_than';
    case GreaterThanOrEqual = 'greater_than_or_equal';
    case LessThan = 'less_than';
    case LessThanOrEqual = 'less_than_or_equal';
    case Between = 'between';
    case InPeriod = 'in_period';
    case In = 'in';
    case NotIn = 'not_in';
    case IsTrue = 'is_true';
    case IsFalse = 'is_false';
    case IsEmpty = 'is_empty';
    case IsNotEmpty = 'is_not_empty';

    /**
     * @return list<self>
     */
    public static function forType(FieldType $type): array
    {
        return match ($type) {
            FieldType::String => [
                self::Equals, self::NotEquals, self::Contains, self::NotContains, self::StartsWith, self::EndsWith,
                self::In, self::NotIn, self::IsEmpty, self::IsNotEmpty,
            ],
            FieldType::Integer, FieldType::Decimal => [
                self::Equals, self::NotEquals, self::GreaterThan, self::GreaterThanOrEqual, self::LessThan, self::LessThanOrEqual,
                self::Between, self::In, self::NotIn, self::IsEmpty, self::IsNotEmpty,
            ],
            FieldType::Date, FieldType::DateTime => [
                self::InPeriod, self::Equals, self::NotEquals, self::GreaterThan, self::GreaterThanOrEqual, self::LessThan, self::LessThanOrEqual,
                self::Between, self::IsEmpty, self::IsNotEmpty,
            ],
            FieldType::Boolean => [self::IsTrue, self::IsFalse, self::IsEmpty, self::IsNotEmpty],
            FieldType::Enum => [self::Equals, self::NotEquals, self::In, self::NotIn, self::IsEmpty, self::IsNotEmpty],
        };
    }

    public function supports(FieldType $type): bool
    {
        return in_array($this, self::forType($type), true);
    }

    public function valueKind(): FilterValueKind
    {
        return match ($this) {
            self::IsTrue, self::IsFalse, self::IsEmpty, self::IsNotEmpty => FilterValueKind::None,
            self::Between => FilterValueKind::Range,
            self::InPeriod => FilterValueKind::Period,
            self::In, self::NotIn => FilterValueKind::Multiple,
            default => FilterValueKind::Single,
        };
    }

    public function getLabel(?FieldType $type = null): string
    {
        if ($type?->isTemporal()) {
            $temporal = match ($this) {
                self::GreaterThan => 'after',
                self::GreaterThanOrEqual => 'on_or_after',
                self::LessThan => 'before',
                self::LessThanOrEqual => 'on_or_before',
                default => null,
            };

            if ($temporal !== null) {
                return __("filament-report-suite::reports.filters.operators.{$temporal}");
            }
        }

        return __("filament-report-suite::reports.filters.operators.{$this->value}");
    }
}
