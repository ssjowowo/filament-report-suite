<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Ssjowowo\FilamentReportSuite\Definition\FilterOperator;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;

/**
 * When a scheduled report is sent: always, or only when its row count or a total meets a condition (an alert).
 */
final readonly class ScheduleCondition
{
    public const array OPERATORS = [
        FilterOperator::GreaterThan,
        FilterOperator::GreaterThanOrEqual,
        FilterOperator::LessThan,
        FilterOperator::LessThanOrEqual,
        FilterOperator::Equals,
        FilterOperator::NotEquals,
    ];

    public function __construct(
        public ConditionType $type = ConditionType::Always,
        public FilterOperator $operator = FilterOperator::GreaterThan,
        public float $value = 0,
        public ?string $column = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fromArray(?array $data): self
    {
        $operator = FilterOperator::tryFrom((string) ($data['operator'] ?? ''));

        return new self(
            type: ConditionType::tryFrom((string) ($data['type'] ?? '')) ?? ConditionType::Always,
            operator: in_array($operator, self::OPERATORS, true) ? $operator : FilterOperator::GreaterThan,
            value: is_numeric($data['value'] ?? null) ? (float) $data['value'] : 0.0,
            column: filled($data['column'] ?? null) ? (string) $data['column'] : null,
        );
    }

    /**
     * @return array{type: string, operator: string, value: float, column: string|null}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'operator' => $this->operator->value, 'value' => $this->value, 'column' => $this->column];
    }

    public function matches(ReportResult $result): bool
    {
        $actual = match ($this->type) {
            ConditionType::Always => null,
            ConditionType::RowCount => $result->count(),
            ConditionType::Total => $this->total($result),
        };

        if ($this->type === ConditionType::Always) {
            return true;
        }

        if (! is_numeric($actual)) {
            return false;
        }

        $actual = (float) $actual;

        return match ($this->operator) {
            FilterOperator::GreaterThan => $actual > $this->value,
            FilterOperator::GreaterThanOrEqual => $actual >= $this->value,
            FilterOperator::LessThan => $actual < $this->value,
            FilterOperator::LessThanOrEqual => $actual <= $this->value,
            FilterOperator::NotEquals => abs($actual - $this->value) >= PHP_FLOAT_EPSILON,
            default => abs($actual - $this->value) < PHP_FLOAT_EPSILON,
        };
    }

    /**
     * The total of the condition's column: a summary value, a pivot's grand total, or a table column's total.
     */
    protected function total(ReportResult $result): mixed
    {
        $totals = $result->totals() ?? [];

        foreach ($result->columns() as $column) {
            if ($column->key === $this->column || ($this->column === null && array_key_exists($column->alias, $totals) && $column->isNumeric())) {
                return $totals[$column->alias] ?? null;
            }
        }

        return null;
    }
}
