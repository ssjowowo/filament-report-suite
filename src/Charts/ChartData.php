<?php

namespace Ssjowowo\FilamentReportSuite\Charts;

use Ssjowowo\FilamentReportSuite\Definition\AggregateFunction;
use Ssjowowo\FilamentReportSuite\Definition\ChartDefinition;
use Ssjowowo\FilamentReportSuite\Definition\ReportType;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;

/**
 * Turns a summary or pivot report's results into Chart.js data.
 *
 * - A summary with one group: the group's values along the axis, one series per aggregate.
 * - A summary with two or more groups and one aggregate: the first group along the axis, one series per value of the second.
 * - A pivot: the row groups along the axis, one series per pivot column.
 *
 * Series use a fixed, colorblind-checked categorical order. Series past the eighth fold into "Other"
 * when their values can be added up (counts and sums); otherwise they're left out.
 */
class ChartData
{
    /**
     * Categorical colors, in order (validated for color vision deficiency on light and dark surfaces).
     *
     * @var list<string>
     */
    public const array COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

    protected const int MAX_POINTS = 200;

    /**
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     */
    public static function make(ReportResult $result, ChartDefinition $chart): array
    {
        $definition = $result->definition();
        $columns = collect($result->columns());
        $groups = $columns->filter(fn (ResultColumn $column): bool => str_starts_with($column->alias, 'g_'))->values()->all();
        $rows = is_array($rows = $result->rows(self::MAX_POINTS)) ? $rows : iterator_to_array($rows, false);

        if ($definition->type === ReportType::Pivot) {
            $series = $columns->filter(fn (ResultColumn $column): bool => str_starts_with($column->alias, 'p_'))->values()->all();

            return self::build($chart, self::labels($rows, $groups), self::seriesFromColumns($rows, $series), $definition->aggregates[0]->function ?? null);
        }

        $aggregates = $columns->filter(fn (ResultColumn $column): bool => str_starts_with($column->alias, 'a_'))->values()->all();

        if (count($groups) >= 2 && count($aggregates) === 1) {
            return self::build($chart, ...self::splitBySecondGroup($rows, $groups, $aggregates[0]), aggregate: $definition->aggregates[0]->function);
        }

        return self::build($chart, self::labels($rows, $groups), self::seriesFromColumns($rows, $aggregates), aggregate: null);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<ResultColumn>  $groups
     * @return list<string>
     */
    protected static function labels(array $rows, array $groups): array
    {
        return array_map(
            fn (array $row): string => collect($groups)
                ->map(fn (ResultColumn $column): string => $column->display($row[$column->alias] ?? null) ?? __('filament-report-suite::reports.values.empty'))
                ->implode(' · '),
            $rows,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<ResultColumn>  $columns
     * @return list<array{label: string, data: list<float|null>}>
     */
    protected static function seriesFromColumns(array $rows, array $columns): array
    {
        return array_map(fn (ResultColumn $column): array => [
            'label' => $column->label,
            'data' => array_map(fn (array $row): ?float => self::number($row[$column->alias] ?? null), $rows),
        ], $columns);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<ResultColumn>  $groups
     * @return array{0: list<string>, 1: list<array{label: string, data: list<float|null>}>}
     */
    protected static function splitBySecondGroup(array $rows, array $groups, ResultColumn $aggregate): array
    {
        [$axis, $split] = $groups;

        $labels = [];
        $seriesLabels = [];
        $values = [];

        foreach ($rows as $row) {
            $label = $axis->display($row[$axis->alias] ?? null) ?? __('filament-report-suite::reports.values.empty');
            $seriesLabel = $split->display($row[$split->alias] ?? null) ?? __('filament-report-suite::reports.values.empty');

            $labels[$label] = true;
            $seriesLabels[$seriesLabel] = true;
            $values[$seriesLabel][$label] = self::number($row[$aggregate->alias] ?? null);
        }

        $labels = array_keys($labels);

        return [$labels, array_map(fn (string $seriesLabel): array => [
            'label' => $seriesLabel,
            'data' => array_map(fn (string $label): ?float => $values[$seriesLabel][$label] ?? null, $labels),
        ], array_keys($seriesLabels))];
    }

    /**
     * @param  list<string>  $labels
     * @param  list<array{label: string, data: list<float|null>}>  $series
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     */
    protected static function build(ChartDefinition $chart, array $labels, array $series, ?AggregateFunction $aggregate): array
    {
        $additive = in_array($aggregate, [AggregateFunction::Count, AggregateFunction::Sum, null], true);

        // A combination of groups with no records counts and sums to zero, rather than leaving a gap.
        if (in_array($aggregate, [AggregateFunction::Count, AggregateFunction::CountDistinct, AggregateFunction::Sum], true)) {
            $series = array_map(fn (array $dataset): array => [
                ...$dataset,
                'data' => array_map(fn (?float $value): float => $value ?? 0.0, $dataset['data']),
            ], $series);
        }

        if ($chart->type->isCircular()) {
            $data = $series[0]['data'] ?? [];
            [$labels, $data] = self::foldSlices($labels, $data, $additive);

            return [
                'labels' => $labels,
                'datasets' => [[
                    'label' => $series[0]['label'] ?? '',
                    'data' => $data,
                    'backgroundColor' => array_map(fn (int $index): string => self::COLORS[$index % count(self::COLORS)], array_keys($data)),
                    'borderWidth' => 2,
                ]],
            ];
        }

        $series = self::foldSeries($series, $additive && $aggregate !== null);

        return [
            'labels' => $labels,
            'datasets' => array_map(fn (array $dataset, int $index): array => [
                ...$dataset,
                'backgroundColor' => self::COLORS[$index],
                'borderColor' => self::COLORS[$index],
                'borderWidth' => 2,
                'borderRadius' => 4,
                'pointRadius' => 4,
                'tension' => 0,
                'fill' => false,
            ], $series, array_keys($series)),
        ];
    }

    /**
     * @param  list<array{label: string, data: list<float|null>}>  $series
     * @return list<array{label: string, data: list<float|null>}>
     */
    protected static function foldSeries(array $series, bool $additive): array
    {
        $max = count(self::COLORS);

        if (count($series) <= $max) {
            return $series;
        }

        if (! $additive) {
            return array_slice($series, 0, $max);
        }

        $kept = array_slice($series, 0, $max - 1);
        $other = array_slice($series, $max - 1);

        $kept[] = [
            'label' => __('filament-report-suite::reports.charts.other'),
            'data' => array_map(
                fn (int $index): float => array_sum(array_map(fn (array $dataset): float => $dataset['data'][$index] ?? 0, $other)),
                array_keys($other[0]['data']),
            ),
        ];

        return $kept;
    }

    /**
     * @param  list<string>  $labels
     * @param  list<float|null>  $data
     * @return array{0: list<string>, 1: list<float|null>}
     */
    protected static function foldSlices(array $labels, array $data, bool $additive): array
    {
        $max = count(self::COLORS);

        if (count($data) <= $max) {
            return [$labels, $data];
        }

        if (! $additive) {
            return [array_slice($labels, 0, $max), array_slice($data, 0, $max)];
        }

        return [
            [...array_slice($labels, 0, $max - 1), __('filament-report-suite::reports.charts.other')],
            [...array_slice($data, 0, $max - 1), array_sum(array_slice($data, $max - 1))],
        ];
    }

    protected static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
