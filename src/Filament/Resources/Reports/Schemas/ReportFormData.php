<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Ssjowowo\FilamentReportSuite\Definition\AggregateDefinition;
use Ssjowowo\FilamentReportSuite\Definition\AggregateFunction;
use Ssjowowo\FilamentReportSuite\Definition\CalculationDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ColumnDefinition;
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
use Ssjowowo\FilamentReportSuite\Definition\SortDefinition;
use Ssjowowo\FilamentReportSuite\Expressions\FormulaFields;
use Ssjowowo\FilamentReportSuite\Expressions\InvalidExpression;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;

/**
 * Converts between the report builder's form state and a report definition.
 */
class ReportFormData
{
    /**
     * Turns validated form data into report attributes, stopping the save if the report can't run.
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, description: string|null, source: string, definition: array<string, mixed>}
     *
     * @throws Halt
     */
    public static function toAttributes(array $data): array
    {
        $definition = static::toDefinition($data);

        try {
            app(ReportCompiler::class)->compile($definition);
        } catch (InvalidReportDefinition $exception) {
            Notification::make()
                ->title(__('filament-report-suite::reports.notifications.invalid'))
                ->body($exception->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }

        return [
            'name' => (string) $data['name'],
            'description' => $data['description'] ?? null,
            'source' => $definition->source,
            'definition' => $definition->toArray(),
        ];
    }

    /**
     * Builds a definition from (possibly incomplete) form state.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidReportDefinition
     */
    public static function toDefinition(array $data): ReportDefinition
    {
        $type = ReportType::tryFrom((string) ($data['type'] ?? '')) ?? ReportType::Table;
        $pivotAggregate = is_array($data['pivot_aggregate'] ?? null) ? $data['pivot_aggregate'] : [];

        return ReportDefinition::fromArray([
            'type' => $type->value,
            'source' => (string) ($data['source'] ?? ''),
            'calculations' => static::calculationsFromForm($data['calculations'] ?? [], is_string($data['source'] ?? null) ? $data['source'] : null),
            'columns' => $type === ReportType::Table
                ? static::items($data['columns'] ?? [], fn (array $column): array => [
                    'key' => $column['key'] ?? null,
                    'field' => $column['field'],
                    'label' => $column['label'] ?? null,
                    'format' => static::format($column),
                    'total' => $column['total'] ?? null,
                ])
                : [],
            'groups' => $type === ReportType::Table ? [] : static::items($data['groups'] ?? [], static::group(...)),
            'aggregates' => match ($type) {
                ReportType::Table => [],
                ReportType::Summary => static::items($data['aggregates'] ?? [], static::aggregate(...), requiresField: false),
                ReportType::Pivot => filled($pivotAggregate['function'] ?? null) ? [static::aggregate($pivotAggregate)] : [],
            },
            'pivot_column' => $type === ReportType::Pivot && filled($data['pivot_column']['field'] ?? null)
                ? static::group($data['pivot_column'])
                : null,
            'filters' => [
                'match' => $data['filter_match'] ?? FilterMatch::All->value,
                'conditions' => static::conditionsFromBuilder(is_array($data['filters'] ?? null) ? $data['filters'] : []),
            ],
            'sorts' => static::items($data['sorts'] ?? [], fn (array $sort): array => [
                'field' => $sort['field'],
                'direction' => $sort['direction'] ?? null,
            ]),
            'limit' => $data['limit'] ?? null,
            'formatting' => static::items($data['formatting'] ?? [], fn (array $rule): array => [
                'column' => $rule['column'] ?? null,
                'operator' => $rule['operator'] ?? null,
                'value' => $rule['value'] ?? null,
                'color' => $rule['color'] ?? null,
            ], requiresField: false),
            'chart' => $type !== ReportType::Table && filled($data['chart_type'] ?? null)
                ? ['type' => $data['chart_type'], 'stacked' => (bool) ($data['chart_stacked'] ?? false)]
                : null,
            'show_totals' => (bool) ($data['show_totals'] ?? true),
        ]);
    }

    /**
     * Calculated fields from the form, with field names in their formulas turned back into paths.
     *
     * @param  mixed  $items  Repeater state.
     * @return list<array{key: string, label: string, expression: string}>
     */
    public static function calculationsFromForm(mixed $items, ?string $source = null): array
    {
        $fields = FormulaFields::forSource($source);

        return static::items($items, fn (array $calculation): array => [
            'key' => (string) ($calculation['key'] ?? ''),
            'label' => (string) ($calculation['label'] ?? ''),
            'expression' => static::formulaToPaths($fields, (string) ($calculation['expression'] ?? '')),
        ], requiresField: false);
    }

    /**
     * A formula with field names turned into paths. A name that doesn't match a field is left as it is,
     * for the formula's validation to report.
     */
    public static function formulaToPaths(FormulaFields $fields, string $expression): string
    {
        try {
            return $fields->toPaths($expression);
        } catch (InvalidExpression) {
            return $expression;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromReport(Report $report): array
    {
        $definition = $report->reportDefinition();
        $pivotAggregate = $definition->type === ReportType::Pivot ? ($definition->aggregates[0] ?? null) : null;
        $formulaFields = FormulaFields::forSource($report->source);

        return [
            'name' => $report->name,
            'description' => $report->description,
            'source' => $report->source,
            'type' => $definition->type->value,
            'calculations' => static::keyed(array_map(fn (CalculationDefinition $calculation): array => [
                ...$calculation->toArray(),
                'expression' => $formulaFields->toNames($calculation->expression),
            ], $definition->calculations)),
            'columns' => static::keyed(array_map(fn (ColumnDefinition $column): array => [
                ...Arr::except($column->toArray(), 'format'),
                ...$column->format->toArray(),
            ], $definition->columns)),
            'groups' => static::keyed(array_map(fn (GroupDefinition $group): array => $group->toArray(), $definition->groups)),
            'aggregates' => $definition->type === ReportType::Summary
                ? static::keyed(array_map(static::aggregateData(...), $definition->aggregates))
                : [],
            'pivot_column' => $definition->pivotColumn?->toArray() ?? ['field' => null, 'bucket' => null],
            'pivot_aggregate' => $pivotAggregate === null
                ? ['function' => AggregateFunction::Count->value, 'field' => null]
                : static::aggregateData($pivotAggregate),
            'show_totals' => $definition->showTotals,
            'filter_match' => $definition->filters->match->value,
            'filters' => static::builderFromConditions($definition->filters->conditions),
            'sorts' => static::keyed(array_map(fn (SortDefinition $sort): array => $sort->toArray(), $definition->sorts)),
            'limit' => $definition->limit,
            'formatting' => static::keyed(array_map(fn (FormattingRule $rule): array => $rule->toArray(), $definition->formatting)),
            'chart_type' => $definition->chart?->type->value,
            'chart_stacked' => $definition->chart->stacked ?? false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function aggregateData(AggregateDefinition $aggregate): array
    {
        return [...Arr::except($aggregate->toArray(), 'format'), ...$aggregate->format->toArray()];
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    protected static function group(array $group): array
    {
        return [
            'key' => $group['key'] ?? null,
            'field' => $group['field'],
            'bucket' => $group['bucket'] ?? null,
            'label' => $group['label'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $aggregate
     * @return array<string, mixed>
     */
    protected static function aggregate(array $aggregate): array
    {
        return [
            'key' => $aggregate['key'] ?? null,
            'function' => $aggregate['function'] ?? null,
            'field' => $aggregate['field'] ?? null,
            'label' => $aggregate['label'] ?? null,
            'format' => static::format($aggregate),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{decimals: mixed, prefix: mixed, suffix: mixed}
     */
    protected static function format(array $item): array
    {
        return ['decimals' => $item['decimals'] ?? null, 'prefix' => $item['prefix'] ?? null, 'suffix' => $item['suffix'] ?? null];
    }

    /**
     * Maps the complete items of a repeater, skipping those without a field.
     *
     * @template T of array<string, mixed>
     *
     * @param  callable(array<string, mixed>): T  $map
     * @return list<T>
     */
    protected static function items(mixed $items, callable $map, bool $requiresField = true): array
    {
        if (! is_array($items)) {
            return [];
        }

        $mapped = [];

        foreach ($items as $item) {
            if (is_array($item) && (! $requiresField || filled($item['field'] ?? null))) {
                $mapped[] = $map($item);
            }
        }

        return $mapped;
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @return list<array<string, mixed>>
     */
    protected static function conditionsFromBuilder(array $items): array
    {
        $conditions = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data = $item['data'] ?? [];

            if (($item['type'] ?? null) === 'group') {
                $nested = static::conditionsFromBuilder($data['conditions'] ?? []);

                if ($nested !== []) {
                    $conditions[] = ['type' => 'group', 'match' => $data['match'] ?? FilterMatch::All->value, 'conditions' => $nested];
                }

                continue;
            }

            $operator = FilterOperator::tryFrom((string) ($data['operator'] ?? ''));

            if (blank($data['field'] ?? null) || $operator === null) {
                continue;
            }

            $isAsked = (bool) ($data['ask'] ?? false) && $operator->valueKind() !== FilterValueKind::None;

            $conditions[] = [
                'type' => 'condition',
                'field' => $data['field'],
                'operator' => $operator->value,
                'value' => match ($operator->valueKind()) {
                    FilterValueKind::None => null,
                    FilterValueKind::Period => $data['period'] ?? null,
                    FilterValueKind::Single => $data['option'] ?? $data['value'] ?? null,
                    FilterValueKind::Range => [$data['value'] ?? null, $data['value_to'] ?? null],
                    FilterValueKind::Multiple => array_values((array) ($data['options'] ?? $data['values'] ?? [])),
                },
                'parameter' => $isAsked ? (filled($data['parameter'] ?? null) ? (string) $data['parameter'] : Str::lower(Str::random(8))) : null,
                'parameter_label' => $isAsked && filled($data['ask_label'] ?? null) ? (string) $data['ask_label'] : null,
            ];
        }

        return $conditions;
    }

    /**
     * @param  list<FilterCondition|FilterGroup>  $conditions
     * @return array<string, array{type: string, data: array<string, mixed>}>
     */
    protected static function builderFromConditions(array $conditions): array
    {
        $items = [];

        foreach ($conditions as $condition) {
            $items[(string) Str::uuid()] = $condition instanceof FilterGroup
                ? ['type' => 'group', 'data' => [
                    'match' => $condition->match->value,
                    'conditions' => static::builderFromConditions($condition->conditions),
                ]]
                : ['type' => 'condition', 'data' => static::conditionData($condition)];
        }

        return $items;
    }

    /**
     * The value is written to every input it could belong to: only the one shown for the field's type is saved.
     *
     * @return array<string, mixed>
     */
    protected static function conditionData(FilterCondition $condition): array
    {
        $data = [
            'field' => $condition->field,
            'operator' => $condition->operator->value,
            'ask' => $condition->isParameter(),
            'ask_label' => $condition->parameterLabel,
            'parameter' => $condition->parameter,
        ];

        return match ($condition->operator->valueKind()) {
            FilterValueKind::None => $data,
            FilterValueKind::Period => [...$data, 'period' => $condition->value],
            FilterValueKind::Single => [...$data, 'value' => $condition->value, 'option' => $condition->value],
            FilterValueKind::Range => [...$data, 'value' => $condition->value[0] ?? null, 'value_to' => $condition->value[1] ?? null],
            FilterValueKind::Multiple => [...$data, 'values' => (array) $condition->value, 'options' => (array) $condition->value],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, array<string, mixed>>
     */
    protected static function keyed(array $items): array
    {
        return collect($items)->keyBy(fn (): string => (string) Str::uuid())->all();
    }
}
