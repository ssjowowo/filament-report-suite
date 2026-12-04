<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use LogicException;
use Ssjowowo\FilamentReportSuite\Definition\AggregateDefinition;
use Ssjowowo\FilamentReportSuite\Definition\AggregateFunction;
use Ssjowowo\FilamentReportSuite\Definition\CalculationDefinition;
use Ssjowowo\FilamentReportSuite\Definition\DatePeriod;
use Ssjowowo\FilamentReportSuite\Definition\FilterCondition;
use Ssjowowo\FilamentReportSuite\Definition\FilterGroup;
use Ssjowowo\FilamentReportSuite\Definition\FilterMatch;
use Ssjowowo\FilamentReportSuite\Definition\FilterOperator;
use Ssjowowo\FilamentReportSuite\Definition\FilterValueKind;
use Ssjowowo\FilamentReportSuite\Definition\FormattingRule;
use Ssjowowo\FilamentReportSuite\Definition\GroupDefinition;
use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportType;
use Ssjowowo\FilamentReportSuite\Definition\SortDirection;
use Ssjowowo\FilamentReportSuite\Expressions\ExpressionCompiler;
use Ssjowowo\FilamentReportSuite\Expressions\InvalidExpression;
use Ssjowowo\FilamentReportSuite\Expressions\Parser;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;
use Ssjowowo\FilamentReportSuite\Sources\ResolvedField;
use Ssjowowo\FilamentReportSuite\Sources\Source;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;

/**
 * @internal The state of compiling one report: the joins made so far and the query being built.
 */
final class CompilationContext
{
    /**
     * The source's query with the report's joins and filters, before selecting or grouping.
     */
    protected QueryBuilder $query;

    protected string $rootTable;

    protected string $keyName;

    protected ?string $connectionName = null;

    protected Grammar $grammar;

    protected SqlDialect $dialect;

    /**
     * Table aliases of the joins made so far, keyed by relationship path.
     *
     * @var array<string, string>
     */
    protected array $joinAliases = [];

    /**
     * @var array<string, FieldRef>
     */
    protected array $calculations = [];

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        protected SourceRegistry $registry,
        protected Source $source,
        protected ?Panel $panel,
        protected ReportDefinition $definition,
        protected array $parameters,
    ) {}

    public function compile(): ReportResult
    {
        $this->prepare();

        $this->applyGroup($this->query, $this->definition->filters, 'and');

        return match ($this->definition->type) {
            ReportType::Table => $this->compileTable(),
            ReportType::Summary => $this->compileSummary(),
            ReportType::Pivot => $this->compilePivot(),
        };
    }

    /**
     * Starts the query from the source resource's own query.
     */
    public function prepare(): static
    {
        $model = $this->source->newModel();

        $this->query = $this->source->resource::getEloquentQuery()->setEagerLoads([])->toBase()->reorder();
        $this->rootTable = is_string($this->query->from) ? $this->query->from : $model->getTable();
        $this->keyName = $model->getKeyName();
        $this->grammar = $this->query->getGrammar();
        $this->connectionName = $model->getConnectionName();
        $this->dialect = new SqlDialect($model->getConnection());

        return $this;
    }

    protected function compileTable(): CompiledReport
    {
        if ($this->definition->columns === []) {
            throw InvalidReportDefinition::noColumns();
        }

        $selects = [$this->selectAs($this->grammar->wrap("{$this->rootTable}.{$this->keyName}"), ReportRow::KEY)];
        $columns = [];

        foreach ($this->definition->columns as $index => $column) {
            $field = $this->field($column->field);
            $alias = "f_{$index}";

            $selects[] = $this->selectAs($field->sql($this->grammar), $alias);
            $columns[] = new ResultColumn(
                alias: $alias,
                label: $column->label ?? $field->label,
                type: $field->type,
                key: $column->key,
                field: $field->field,
                format: $column->format,
                rules: $this->rulesFor($column->key),
                total: $column->total?->supports($field->type) ? $column->total : null,
            );
        }

        $sorts = [];

        foreach ($this->definition->sorts as $index => $sort) {
            $alias = "s_{$index}";
            $selects[] = $this->selectAs($this->field($sort->field)->sql($this->grammar), $alias);
            $sorts[$alias] = $sort->direction;
        }

        $this->query->select($selects);
        $this->applyLimit($this->query, $sorts, "{$this->rootTable}.{$this->keyName}");

        return new CompiledReport($this->definition, $this->wrap($this->query), $columns, $sorts);
    }

    protected function compileSummary(): CompiledReport
    {
        [$groupSql, $groupColumns] = $this->resolveGroups();
        [$aggregateSql, $aggregateColumns] = $this->resolveAggregates();

        $aggregateSelects = array_map(fn (string $sql, ResultColumn $column): Expression => $this->selectAs($sql, $column->alias), $aggregateSql, $aggregateColumns);

        $totalsQuery = (clone $this->query)->select($aggregateSelects);

        $this->query
            ->select([
                ...array_map(fn (string $sql, ResultColumn $column): Expression => $this->selectAs($sql, $column->alias), $groupSql, $groupColumns),
                ...$aggregateSelects,
                $this->selectAs('ROW_NUMBER() OVER (ORDER BY '.implode(', ', $groupSql).')', ReportRow::KEY),
            ])
            ->groupBy(array_map(fn (string $sql): Expression => new Expression($sql), $groupSql));

        $columns = [...$groupColumns, ...$aggregateColumns];
        $sorts = $this->sortsByKey($columns) ?: collect($groupColumns)->mapWithKeys(fn (ResultColumn $column): array => [$column->alias => SortDirection::Asc])->all();

        $this->applyLimit($this->query, $sorts);

        return new CompiledReport($this->definition, $this->wrap($this->query), $columns, $sorts, $totalsQuery);
    }

    protected function compilePivot(): PivotResult
    {
        [$groupSql, $groupColumns] = $this->resolveGroups();

        $pivot = $this->definition->pivotColumn ?? throw InvalidReportDefinition::noPivotColumn();
        [$pivotSql, $pivotColumn] = $this->resolveGroup($pivot, 'pv');

        $aggregate = $this->definition->aggregates[0] ?? throw InvalidReportDefinition::noAggregates();
        [$aggregateSql, $aggregateColumn] = $this->resolveAggregate($aggregate, 'av');

        $groupSelects = array_map(fn (string $sql, ResultColumn $column): Expression => $this->selectAs($sql, $column->alias), $groupSql, $groupColumns);
        $groupBy = array_map(fn (string $sql): Expression => new Expression($sql), $groupSql);
        $maxColumns = (int) config('filament-report-suite.pivot.max_columns', 50);

        $cells = (clone $this->query)
            ->select([...$groupSelects, $this->selectAs($pivotSql, 'pv'), $this->selectAs($aggregateSql, 'av')])
            ->groupBy([...$groupBy, new Expression($pivotSql)])
            ->get();

        $pivotValues = $cells->pluck('pv')->unique()->sort(fn (mixed $a, mixed $b): int => $this->compareValues($a, $b))->values();

        if ($pivotValues->count() > $maxColumns) {
            throw InvalidReportDefinition::tooManyPivotColumns($maxColumns);
        }

        $rowTotals = (clone $this->query)
            ->select([...$groupSelects, $this->selectAs($aggregateSql, 'av')])
            ->groupBy($groupBy)
            ->get();

        $columnTotals = (clone $this->query)
            ->select([$this->selectAs($pivotSql, 'pv'), $this->selectAs($aggregateSql, 'av')])
            ->groupBy([new Expression($pivotSql)])
            ->get()
            ->mapWithKeys(fn (object $row): array => [$this->tupleKey([$row->pv]) => $row->av]);

        $grandTotal = (clone $this->query)->select([$this->selectAs($aggregateSql, 'av')])->value('av');

        $cellValues = $cells->mapWithKeys(fn (object $row): array => [
            $this->tupleKey([...$this->groupValues($row, $groupColumns), $row->pv]) => $row->av,
        ]);

        $valueColumns = $pivotValues->values()->map(fn (mixed $value, int $index): ResultColumn => new ResultColumn(
            alias: "p_{$index}",
            label: $pivotColumn->display($value) ?? __('filament-report-suite::reports.values.empty'),
            type: $aggregateColumn->type,
            key: $aggregate->key,
            field: $aggregateColumn->field,
            format: $aggregate->format,
            rules: $this->rulesFor($aggregate->key),
        ))->all();

        $totalColumn = new ResultColumn(
            alias: 'rs_total',
            label: __('filament-report-suite::reports.values.total'),
            type: $aggregateColumn->type,
            key: $aggregate->key,
            field: $aggregateColumn->field,
            format: $aggregate->format,
        );

        $rows = $rowTotals->map(function (object $row, int $index) use ($groupColumns, $pivotValues, $cellValues): array {
            $groupValues = $this->groupValues($row, $groupColumns);
            $values = [ReportRow::KEY => $index + 1];

            foreach ($groupColumns as $position => $column) {
                $values[$column->alias] = $groupValues[$position];
            }

            foreach ($pivotValues as $pivotIndex => $pivotValue) {
                $values["p_{$pivotIndex}"] = $cellValues[$this->tupleKey([...$groupValues, $pivotValue])] ?? null;
            }

            $values['rs_total'] = $row->av;

            return $values;
        });

        $rows = $this->sortPivotRows($rows, $groupColumns, $aggregate->key);

        if ($this->definition->limit !== null) {
            $rows = $rows->take($this->definition->limit);
        }

        $showTotals = $this->definition->showTotals;

        return new PivotResult(
            definition: $this->definition,
            columns: [...$groupColumns, ...$valueColumns, ...($showTotals ? [$totalColumn] : [])],
            rows: $rows->values()->all(),
            totals: $showTotals
                ? [
                    ...$pivotValues->mapWithKeys(fn (mixed $value, int $index): array => ["p_{$index}" => $columnTotals[$this->tupleKey([$value])] ?? null])->all(),
                    'rs_total' => $grandTotal,
                ]
                : null,
        );
    }

    /**
     * @return array{0: list<string>, 1: list<ResultColumn>}
     */
    protected function resolveGroups(): array
    {
        if ($this->definition->groups === []) {
            throw InvalidReportDefinition::noGroups();
        }

        $sql = [];
        $columns = [];

        foreach ($this->definition->groups as $index => $group) {
            [$sql[], $columns[]] = $this->resolveGroup($group, "g_{$index}");
        }

        return [$sql, $columns];
    }

    /**
     * @return array{0: string, 1: ResultColumn}
     */
    protected function resolveGroup(GroupDefinition $group, string $alias): array
    {
        $field = $this->field($group->field);
        $bucket = $field->type->isTemporal() ? $group->bucket : null;

        $sql = $bucket === null ? $field->sql($this->grammar) : $this->dialect->dateBucket($field->sql($this->grammar), $bucket);
        $label = $group->label ?? ($bucket === null
            ? $field->label
            : __('filament-report-suite::reports.groups.bucket_label', ['field' => $field->label, 'bucket' => $bucket->getLabel()]));

        return [$sql, new ResultColumn(
            alias: $alias,
            label: $label,
            type: $bucket === null ? $field->type : FieldType::String,
            key: $group->key,
            field: $field->field,
            rules: $this->rulesFor($group->key),
            bucket: $bucket,
        )];
    }

    /**
     * @return array{0: list<string>, 1: list<ResultColumn>}
     */
    protected function resolveAggregates(): array
    {
        if ($this->definition->aggregates === []) {
            throw InvalidReportDefinition::noAggregates();
        }

        $sql = [];
        $columns = [];

        foreach ($this->definition->aggregates as $index => $aggregate) {
            [$sql[], $columns[]] = $this->resolveAggregate($aggregate, "a_{$index}");
        }

        return [$sql, $columns];
    }

    /**
     * @return array{0: string, 1: ResultColumn}
     */
    protected function resolveAggregate(AggregateDefinition $aggregate, string $alias): array
    {
        $function = $aggregate->function;

        if ($aggregate->field === null) {
            if ($function->requiresField()) {
                throw InvalidReportDefinition::aggregateNeedsField($function->getLabel());
            }

            return ['COUNT(*)', new ResultColumn(
                alias: $alias,
                label: $aggregate->label ?? __('filament-report-suite::reports.aggregates.count_records'),
                type: FieldType::Integer,
                key: $aggregate->key,
                format: $aggregate->format,
                rules: $this->rulesFor($aggregate->key),
            )];
        }

        $field = $this->field($aggregate->field);

        if (! $function->supports($field->type)) {
            throw InvalidReportDefinition::unsupportedAggregate($aggregate->field, $function->getLabel());
        }

        $value = $field->sql($this->grammar);

        $sql = match ($function) {
            AggregateFunction::Count => "COUNT({$value})",
            AggregateFunction::CountDistinct => "COUNT(DISTINCT {$value})",
            AggregateFunction::Sum => "SUM({$value})",
            AggregateFunction::Avg => "AVG({$value})",
            AggregateFunction::Min => "MIN({$value})",
            AggregateFunction::Max => "MAX({$value})",
        };

        return [$sql, new ResultColumn(
            alias: $alias,
            label: $aggregate->label ?? __('filament-report-suite::reports.aggregates.label', ['function' => $function->getLabel(), 'field' => $field->label]),
            type: $function->resultType($field->type),
            key: $aggregate->key,
            field: in_array($function, [AggregateFunction::Min, AggregateFunction::Max], true) ? $field->field : null,
            format: $aggregate->format,
            rules: $this->rulesFor($aggregate->key),
        )];
    }

    /**
     * Resolves a field path, or a calculated field (`calc:{key}`), joining related tables as needed.
     */
    public function field(string $path): FieldRef
    {
        if (str_starts_with($path, CalculationDefinition::PATH_PREFIX)) {
            return $this->calculation(substr($path, strlen(CalculationDefinition::PATH_PREFIX)));
        }

        $resolved = $this->registry->resolve($this->source, $path, $this->panel);

        $this->ensureJoined($resolved);

        $table = $resolved->joins === [] ? $this->rootTable : $this->joinAliases[$resolved->relationPath()];

        return new FieldRef(
            path: $path,
            label: $resolved->label(),
            type: $resolved->field->type,
            target: "{$table}.{$resolved->field->column}",
            field: $resolved->field,
        );
    }

    protected function calculation(string $key): FieldRef
    {
        if (isset($this->calculations[$key])) {
            return $this->calculations[$key];
        }

        $calculation = $this->definition->calculation($key)
            ?? throw InvalidReportDefinition::unknownField(CalculationDefinition::PATH_PREFIX.$key);

        $compiler = new ExpressionCompiler($this->dialect, $this->grammar, function (string $path): FieldRef {
            if (str_starts_with($path, CalculationDefinition::PATH_PREFIX)) {
                throw InvalidExpression::make('nested_calculation');
            }

            return $this->field($path);
        });

        try {
            $compiled = $compiler->compile((new Parser)->parse($calculation->expression));
        } catch (InvalidExpression $exception) {
            throw InvalidReportDefinition::invalidCalculation($calculation->label, $exception->getMessage());
        } catch (InvalidReportDefinition $exception) {
            throw InvalidReportDefinition::invalidCalculation($calculation->label, $exception->getMessage());
        }

        return $this->calculations[$key] = new FieldRef(
            path: $calculation->path(),
            label: $calculation->label,
            type: $compiled->type ?? FieldType::String,
            target: new Expression("({$compiled->sql})"),
        );
    }

    protected function ensureJoined(ResolvedField $field): void
    {
        $parentAlias = $this->rootTable;
        $path = '';

        foreach ($field->joins as $join) {
            $path = ltrim("{$path}.{$join['relation']->name}", '.');

            if (! isset($this->joinAliases[$path])) {
                $alias = 'rs_j'.(count($this->joinAliases) + 1);
                [$relatedColumn, $parentColumn] = $join['relation']->joinColumns();

                $related = $join['source']->resource::getEloquentQuery()->setEagerLoads([])->toBase()->reorder();

                $this->query->leftJoinSub($related, $alias, "{$alias}.{$relatedColumn}", '=', "{$parentAlias}.{$parentColumn}");
                $this->joinAliases[$path] = $alias;
            }

            $parentAlias = $this->joinAliases[$path];
        }
    }

    /**
     * @param  array<string, SortDirection>  $sorts
     */
    protected function applyLimit(QueryBuilder $query, array $sorts, ?string $tieBreaker = null): void
    {
        if ($this->definition->limit === null) {
            return;
        }

        foreach ($sorts as $alias => $direction) {
            $query->orderBy($alias, $direction->value);
        }

        if ($tieBreaker !== null) {
            $query->orderBy($tieBreaker);
        }

        $query->limit($this->definition->limit);
    }

    /**
     * Sorts of summaries and pivots refer to output columns by key.
     *
     * @param  list<ResultColumn>  $columns
     * @return array<string, SortDirection>
     */
    protected function sortsByKey(array $columns): array
    {
        $sorts = [];

        foreach ($this->definition->sorts as $sort) {
            $column = collect($columns)->first(fn (ResultColumn $column): bool => $column->key === $sort->field)
                ?? throw InvalidReportDefinition::unknownSortColumn($sort->field);

            $sorts[$column->alias] = $sort->direction;
        }

        return $sorts;
    }

    /**
     * @template TRow of array<string, mixed>
     *
     * @param  Collection<int, TRow>  $rows
     * @param  list<ResultColumn>  $groupColumns
     * @return Collection<int, TRow>
     */
    protected function sortPivotRows(Collection $rows, array $groupColumns, string $aggregateKey): Collection
    {
        $sorts = [];

        foreach ($this->definition->sorts as $sort) {
            if ($sort->field === $aggregateKey) {
                $sorts['rs_total'] = $sort->direction;

                continue;
            }

            $column = collect($groupColumns)->first(fn (ResultColumn $column): bool => $column->key === $sort->field)
                ?? throw InvalidReportDefinition::unknownSortColumn($sort->field);

            $sorts[$column->alias] = $sort->direction;
        }

        if ($sorts === []) {
            $sorts = collect($groupColumns)->mapWithKeys(fn (ResultColumn $column): array => [$column->alias => SortDirection::Asc])->all();
        }

        return $rows->sort(function (array $a, array $b) use ($sorts): int {
            foreach ($sorts as $alias => $direction) {
                $comparison = $this->compareValues($a[$alias], $b[$alias]);

                if ($comparison !== 0) {
                    return $direction === SortDirection::Desc && $a[$alias] !== null && $b[$alias] !== null ? -$comparison : $comparison;
                }
            }

            return 0;
        })->values();
    }

    /**
     * Compares two values for sorting, with empty values last.
     */
    protected function compareValues(mixed $a, mixed $b): int
    {
        return match (true) {
            $a === null && $b === null => 0,
            $a === null => 1,
            $b === null => -1,
            is_numeric($a) && is_numeric($b) => (float) $a <=> (float) $b,
            default => strnatcasecmp((string) $a, (string) $b),
        };
    }

    /**
     * @param  list<ResultColumn>  $groupColumns
     * @return list<mixed>
     */
    protected function groupValues(object $row, array $groupColumns): array
    {
        return array_map(fn (ResultColumn $column): mixed => $row->{$column->alias}, $groupColumns);
    }

    /**
     * @param  list<mixed>  $values
     */
    protected function tupleKey(array $values): string
    {
        return json_encode(array_map(fn (mixed $value): ?string => $value === null ? null : (string) $value, $values), JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<FormattingRule>
     */
    protected function rulesFor(string $key): array
    {
        return array_values(array_filter($this->definition->formatting, fn (FormattingRule $rule): bool => $rule->column === $key));
    }

    /**
     * @return Expression<literal-string|int|float>
     */
    protected function selectAs(string $sql, string $alias): Expression
    {
        return new Expression("{$sql} as {$this->grammar->wrap($alias)}");
    }

    /**
     * @return Builder<ReportRow>
     */
    protected function wrap(QueryBuilder $query): Builder
    {
        return (new ReportRow)->setConnection($this->connectionName)->newQuery()->fromSub($query, ReportRow::TABLE);
    }

    protected function applyGroup(QueryBuilder $query, FilterGroup $group, string $boolean): void
    {
        if ($group->conditions === []) {
            return;
        }

        $innerBoolean = $group->match === FilterMatch::All ? 'and' : 'or';

        $query->where(function (QueryBuilder $query) use ($group, $innerBoolean): void {
            foreach ($group->conditions as $condition) {
                if ($condition instanceof FilterGroup) {
                    $this->applyGroup($query, $condition, $innerBoolean);
                } else {
                    $this->applyCondition($query, $condition, $innerBoolean);
                }
            }
        }, boolean: $boolean);
    }

    protected function applyCondition(QueryBuilder $query, FilterCondition $condition, string $boolean): void
    {
        if ($condition->isParameter()) {
            $value = $this->parameters[$condition->parameter] ?? null;
            $value = $this->isBlank($value) ? $condition->value : $value;

            // A parameter left empty doesn't filter.
            if ($this->isBlank($value)) {
                return;
            }

            $condition = $condition->withValue($value);
        }

        $field = $this->field($condition->field);
        $type = $field->type;
        $operator = $condition->operator;

        if (! $operator->supports($type)) {
            throw InvalidReportDefinition::unsupportedOperator($condition->field, $operator->value);
        }

        $column = $field->target;
        $value = $this->value($condition);
        $temporal = $type->isTemporal();

        match ($operator) {
            FilterOperator::Equals => $temporal
                ? $query->whereDate($column, '=', $value, $boolean)
                : $query->where($column, '=', $value, $boolean),
            FilterOperator::NotEquals => $query->where(fn (QueryBuilder $query) => ($temporal
                ? $query->whereDate($column, '!=', $value)
                : $query->where($column, '!=', $value))->orWhereNull($column), boolean: $boolean),
            FilterOperator::Contains => $query->whereLike($column, "%{$value}%", boolean: $boolean),
            FilterOperator::NotContains => $query->where(fn (QueryBuilder $query) => $query->whereNotLike($column, "%{$value}%")->orWhereNull($column), boolean: $boolean),
            FilterOperator::StartsWith => $query->whereLike($column, "{$value}%", boolean: $boolean),
            FilterOperator::EndsWith => $query->whereLike($column, "%{$value}", boolean: $boolean),
            FilterOperator::GreaterThan, FilterOperator::GreaterThanOrEqual, FilterOperator::LessThan, FilterOperator::LessThanOrEqual => $temporal
                ? $query->whereDate($column, $this->sqlOperator($operator), $value, $boolean)
                : $query->where($column, $this->sqlOperator($operator), $value, $boolean),
            FilterOperator::Between => $this->applyBetween($query, $column, $value, $temporal, $boolean),
            FilterOperator::InPeriod => $this->applyBetween($query, $column, [$value[0]->toDateString(), $value[1]->toDateString()], true, $boolean),
            FilterOperator::In => $query->whereIn($column, $value, $boolean),
            FilterOperator::NotIn => $query->where(fn (QueryBuilder $query) => $query->whereNotIn($column, $value)->orWhereNull($column), boolean: $boolean),
            FilterOperator::IsTrue => $query->where($column, '=', true, $boolean),
            FilterOperator::IsFalse => $query->where($column, '=', false, $boolean),
            FilterOperator::IsEmpty => $type === FieldType::String
                ? $query->where(fn (QueryBuilder $query) => $query->whereNull($column)->orWhere($column, '=', ''), boolean: $boolean)
                : $query->whereNull($column, $boolean),
            FilterOperator::IsNotEmpty => $type === FieldType::String
                ? $query->where(fn (QueryBuilder $query) => $query->whereNotNull($column)->where($column, '!=', ''), boolean: $boolean)
                : $query->whereNotNull($column, $boolean),
        };
    }

    /**
     * @param  string|Expression<literal-string|int|float>  $column
     * @param  array{0: mixed, 1: mixed}  $range
     */
    protected function applyBetween(QueryBuilder $query, string|Expression $column, array $range, bool $temporal, string $boolean): void
    {
        [$from, $to] = $range;

        $query->where(function (QueryBuilder $query) use ($column, $from, $to, $temporal): void {
            if (filled($from)) {
                $temporal ? $query->whereDate($column, '>=', $from) : $query->where($column, '>=', $from);
            }

            if (filled($to)) {
                $temporal ? $query->whereDate($column, '<=', $to) : $query->where($column, '<=', $to);
            }
        }, boolean: $boolean);
    }

    /**
     * Checks the condition's value has the shape its operator needs.
     */
    protected function value(FilterCondition $condition): mixed
    {
        $value = $condition->value;

        return match ($condition->operator->valueKind()) {
            FilterValueKind::None => null,
            FilterValueKind::Single => is_scalar($value) && filled($value)
                ? $value
                : throw InvalidReportDefinition::missingValue($condition->field),
            FilterValueKind::Range => is_array($value) && (filled($value[0] ?? null) || filled($value[1] ?? null))
                ? [$value[0] ?? null, $value[1] ?? null]
                : throw InvalidReportDefinition::missingValue($condition->field),
            FilterValueKind::Multiple => is_array($value) && array_filter($value, filled(...)) !== []
                ? array_values(array_filter($value, filled(...)))
                : throw InvalidReportDefinition::missingValue($condition->field),
            FilterValueKind::Period => (is_string($value) ? DatePeriod::tryFrom($value) : null)?->range()
                ?? throw InvalidReportDefinition::missingValue($condition->field),
        };
    }

    protected function isBlank(mixed $value): bool
    {
        if (is_array($value)) {
            return array_filter($value, filled(...)) === [];
        }

        return blank($value);
    }

    protected function sqlOperator(FilterOperator $operator): string
    {
        return match ($operator) {
            FilterOperator::GreaterThan => '>',
            FilterOperator::GreaterThanOrEqual => '>=',
            FilterOperator::LessThan => '<',
            FilterOperator::LessThanOrEqual => '<=',
            default => throw new LogicException("The [{$operator->value}] operator isn't a comparison."),
        };
    }
}
