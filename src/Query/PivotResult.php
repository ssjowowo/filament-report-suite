<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;

/**
 * The results of a pivot report, reshaped in memory from a grouped query.
 */
final readonly class PivotResult implements ReportResult
{
    /**
     * @param  list<ResultColumn>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $totals
     */
    public function __construct(
        private ReportDefinition $definition,
        private array $columns,
        private array $rows,
        private ?array $totals,
    ) {}

    public function definition(): ReportDefinition
    {
        return $this->definition;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function rows(?int $limit = null): iterable
    {
        return $limit === null ? $this->rows : array_slice($this->rows, 0, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allRows(): array
    {
        return $this->rows;
    }

    public function count(): int
    {
        return count($this->rows);
    }

    public function totals(): ?array
    {
        return $this->totals;
    }
}
