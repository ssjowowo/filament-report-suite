<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Colors a result column's cells that meet a condition.
 */
final readonly class FormattingRule
{
    /**
     * Operators that can be checked against a single cell value.
     *
     * @var list<FilterOperator>
     */
    public const array OPERATORS = [
        FilterOperator::Equals, FilterOperator::NotEquals, FilterOperator::GreaterThan, FilterOperator::GreaterThanOrEqual,
        FilterOperator::LessThan, FilterOperator::LessThanOrEqual, FilterOperator::Contains, FilterOperator::IsEmpty,
        FilterOperator::IsNotEmpty, FilterOperator::IsTrue, FilterOperator::IsFalse,
    ];

    public function __construct(
        public string $column,
        public FilterOperator $operator,
        public mixed $value,
        public RuleColor $color,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            column: (string) ($data['column'] ?? ''),
            operator: FilterOperator::tryFrom((string) ($data['operator'] ?? '')) ?? FilterOperator::Equals,
            value: $data['value'] ?? null,
            color: RuleColor::tryFrom((string) ($data['color'] ?? '')) ?? RuleColor::Danger,
        );
    }

    /**
     * @return array{column: string, operator: string, value: mixed, color: string}
     */
    public function toArray(): array
    {
        return ['column' => $this->column, 'operator' => $this->operator->value, 'value' => $this->value, 'color' => $this->color->value];
    }

    public function matches(mixed $cell): bool
    {
        $empty = $cell === null || $cell === '';

        return match ($this->operator) {
            FilterOperator::IsEmpty => $empty,
            FilterOperator::IsNotEmpty => ! $empty,
            FilterOperator::IsTrue => ! $empty && (bool) $cell,
            FilterOperator::IsFalse => ! $empty && ! $cell,
            FilterOperator::Contains => ! $empty && mb_stripos((string) $cell, (string) $this->value) !== false,
            default => ! $empty && $this->compare($cell),
        };
    }

    protected function compare(mixed $cell): bool
    {
        $comparison = $this->comparison($cell, $this->value);

        return match ($this->operator) {
            FilterOperator::Equals => $comparison === 0,
            FilterOperator::NotEquals => $comparison !== 0,
            FilterOperator::GreaterThan => $comparison > 0,
            FilterOperator::GreaterThanOrEqual => $comparison >= 0,
            FilterOperator::LessThan => $comparison < 0,
            FilterOperator::LessThanOrEqual => $comparison <= 0,
            default => false,
        };
    }

    protected function comparison(mixed $cell, mixed $value): int
    {
        if (is_numeric($cell) && is_numeric($value)) {
            return (float) $cell <=> (float) $value;
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) && is_string($cell) && preg_match('/^\d{4}-\d{2}-\d{2}/', $cell)) {
            try {
                return CarbonImmutable::parse($cell)->startOfDay() <=> CarbonImmutable::parse($value)->startOfDay();
            } catch (Throwable) {
                // Fall through to a text comparison.
            }
        }

        return strcasecmp((string) $cell, (string) $value) <=> 0;
    }
}
