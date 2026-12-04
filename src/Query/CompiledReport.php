<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Ssjowowo\FilamentReportSuite\Definition\AggregateFunction;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\SortDirection;

/**
 * The results of a table or summary report, read with a query so they can be paginated and sorted.
 */
final class CompiledReport implements ReportResult
{
    /**
     * @var array<string, mixed>|false|null
     */
    private array|false|null $totals = false;

    /**
     * @param  Builder<ReportRow>  $query  Unsorted, so that tables can apply their own sorting.
     * @param  list<ResultColumn>  $columns
     * @param  array<string, SortDirection>  $sorts  The report's sort order, as aliases of selected columns.
     * @param  QueryBuilder|null  $totalsQuery  For summaries: the aggregates over all matching records.
     */
    public function __construct(
        private ReportDefinition $definition,
        private Builder $query,
        private array $columns,
        private array $sorts,
        private ?QueryBuilder $totalsQuery = null,
    ) {}

    public function definition(): ReportDefinition
    {
        return $this->definition;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    /**
     * @return Builder<ReportRow>
     */
    public function query(): Builder
    {
        return $this->query->clone();
    }

    /**
     * @return Builder<ReportRow>
     */
    public function sortedQuery(): Builder
    {
        return $this->applySorts($this->query());
    }

    /**
     * @param  Builder<ReportRow>  $query
     * @return Builder<ReportRow>
     */
    public function applySorts(Builder $query): Builder
    {
        foreach ($this->sorts as $alias => $direction) {
            $query->orderBy(ReportRow::TABLE.'.'.$alias, $direction->value);
        }

        return $query->orderBy(ReportRow::TABLE.'.'.ReportRow::KEY);
    }

    public function rows(?int $limit = null): iterable
    {
        $query = $this->sortedQuery()->toBase();

        $rows = $limit === null ? $query->lazy(500) : $query->limit($limit)->get();

        foreach ($rows as $row) {
            yield (array) $row;
        }
    }

    public function count(): int
    {
        return $this->query()->toBase()->count();
    }

    public function totals(): ?array
    {
        if ($this->totals !== false) {
            return $this->totals;
        }

        if ($this->totalsQuery !== null) {
            return $this->totals = $this->definition->showTotals ? (array) ($this->totalsQuery->first() ?? []) : null;
        }

        $columns = array_filter($this->columns, fn (ResultColumn $column): bool => $column->total !== null);

        if ($columns === []) {
            return $this->totals = null;
        }

        $query = $this->query()->toBase();
        $grammar = $query->getGrammar();

        $query->select(array_map(function (ResultColumn $column) use ($grammar): Expression {
            $wrapped = $grammar->wrap(ReportRow::TABLE.'.'.$column->alias);
            $aggregate = match ($column->total) {
                AggregateFunction::Count => "COUNT({$wrapped})",
                AggregateFunction::CountDistinct => "COUNT(DISTINCT {$wrapped})",
                default => strtoupper($column->total->value)."({$wrapped})",
            };

            return new Expression("{$aggregate} as {$grammar->wrap($column->alias)}");
        }, array_values($columns)));

        return $this->totals = (array) ($query->first() ?? []);
    }
}
