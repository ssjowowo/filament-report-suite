<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

/**
 * Everything needed to run a report, stored as JSON on the report.
 */
final readonly class ReportDefinition
{
    public const int VERSION = 1;

    /**
     * @param  list<ColumnDefinition>  $columns  Columns of table reports.
     * @param  list<SortDefinition>  $sorts  Field paths for table reports, output column keys for summaries and pivots.
     * @param  list<CalculationDefinition>  $calculations
     * @param  list<GroupDefinition>  $groups  Group rows of summaries and pivots.
     * @param  list<AggregateDefinition>  $aggregates  Values of summaries; pivots use the first.
     * @param  list<FormattingRule>  $formatting
     */
    public function __construct(
        public string $source,
        public array $columns = [],
        public FilterGroup $filters = new FilterGroup,
        public array $sorts = [],
        public ?int $limit = null,
        public ReportType $type = ReportType::Table,
        public array $calculations = [],
        public array $groups = [],
        public array $aggregates = [],
        public ?GroupDefinition $pivotColumn = null,
        public array $formatting = [],
        public ?ChartDefinition $chart = null,
        public bool $showTotals = true,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $version = (int) ($data['version'] ?? self::VERSION);

        if ($version > self::VERSION) {
            throw InvalidReportDefinition::unsupportedVersion($version);
        }

        return new self(
            source: (string) ($data['source'] ?? ''),
            columns: self::list($data['columns'] ?? [], ColumnDefinition::fromArray(...)),
            filters: FilterGroup::fromArray($data['filters'] ?? []),
            sorts: self::list($data['sorts'] ?? [], fn (array $sort): SortDefinition => SortDefinition::fromArray($sort)),
            limit: filled($data['limit'] ?? null) ? max(1, (int) $data['limit']) : null,
            type: ReportType::tryFrom((string) ($data['type'] ?? '')) ?? ReportType::Table,
            calculations: self::list($data['calculations'] ?? [], CalculationDefinition::fromArray(...)),
            groups: self::list($data['groups'] ?? [], GroupDefinition::fromArray(...)),
            aggregates: self::list($data['aggregates'] ?? [], AggregateDefinition::fromArray(...)),
            pivotColumn: filled($data['pivot_column']['field'] ?? null) ? GroupDefinition::fromArray($data['pivot_column'], keyPrefix: 'p') : null,
            formatting: self::list($data['formatting'] ?? [], fn (array $rule): FormattingRule => FormattingRule::fromArray($rule)),
            chart: ChartDefinition::fromArray($data['chart'] ?? null),
            showTotals: (bool) ($data['show_totals'] ?? true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'type' => $this->type->value,
            'source' => $this->source,
            'calculations' => array_map(fn (CalculationDefinition $calculation): array => $calculation->toArray(), $this->calculations),
            'columns' => array_map(fn (ColumnDefinition $column): array => $column->toArray(), $this->columns),
            'groups' => array_map(fn (GroupDefinition $group): array => $group->toArray(), $this->groups),
            'aggregates' => array_map(fn (AggregateDefinition $aggregate): array => $aggregate->toArray(), $this->aggregates),
            'pivot_column' => $this->pivotColumn?->toArray(),
            'filters' => $this->filters->toArray(),
            'sorts' => array_map(fn (SortDefinition $sort): array => $sort->toArray(), $this->sorts),
            'limit' => $this->limit,
            'formatting' => array_map(fn (FormattingRule $rule): array => $rule->toArray(), $this->formatting),
            'chart' => $this->chart?->toArray(),
            'show_totals' => $this->showTotals,
        ];
    }

    public function calculation(string $key): ?CalculationDefinition
    {
        foreach ($this->calculations as $calculation) {
            if ($calculation->key === $key) {
                return $calculation;
            }
        }

        return null;
    }

    /**
     * Filter values to ask for when the report runs.
     *
     * @return list<ReportParameter>
     */
    public function parameters(): array
    {
        return array_map(
            fn (FilterCondition $condition): ReportParameter => new ReportParameter((string) $condition->parameter, (string) $condition->parameterLabel, $condition),
            $this->filters->parameterConditions(),
        );
    }

    /**
     * @template T
     *
     * @param  array<array-key, mixed>  $items
     * @param  callable(array<string, mixed>, int): T  $make
     * @return list<T>
     */
    private static function list(array $items, callable $make): array
    {
        $list = [];

        foreach (array_values($items) as $index => $item) {
            if (is_array($item)) {
                $list[] = $make($item, $index);
            }
        }

        return $list;
    }
}
