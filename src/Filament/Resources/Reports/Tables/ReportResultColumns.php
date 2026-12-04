<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Tables;

use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Ssjowowo\FilamentReportSuite\Query\CompiledReport;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Ssjowowo\FilamentReportSuite\Query\ReportRow;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;
use Ssjowowo\FilamentReportSuite\Sources\FieldType;

/**
 * Table columns for a report's results, formatted by type and colored by the report's formatting rules.
 */
class ReportResultColumns
{
    /**
     * @param  bool  $interactive  Whether columns can be sorted and totals are summarised, as on the run page.
     * @return list<Column>
     */
    public static function make(ReportResult $result, bool $interactive = true): array
    {
        $columns = $result->columns();
        $interactive = $interactive && $result instanceof CompiledReport;
        $totals = $interactive && $result->totals() !== null;

        return array_map(
            fn (ResultColumn $column, int $index): Column => static::column($result, $column, sortable: $interactive, withTotal: $totals, first: $index === 0),
            $columns,
            array_keys($columns),
        );
    }

    protected static function column(ReportResult $result, ResultColumn $column, bool $sortable, bool $withTotal, bool $first): Column
    {
        $tableColumn = $column->type === FieldType::Boolean && $column->bucket === null
            ? IconColumn::make($column->alias)->boolean()
            : TextColumn::make($column->alias)
                ->formatStateUsing(fn (mixed $state): ?string => $column->display($state))
                ->color(fn (mixed $state): ?string => $column->color($state)?->value)
                ->weight(fn (mixed $state): ?string => $column->color($state) === null ? null : 'bold')
                ->alignEnd($column->isNumeric());

        $tableColumn->label($column->label);

        if ($sortable) {
            $tableColumn->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(ReportRow::TABLE.'.'.$column->alias, $direction));
        }

        if ($withTotal) {
            $totals = $result->totals() ?? [];
            $value = $totals[$column->alias] ?? null;

            if ($value !== null || $first) {
                $tableColumn->summarize(
                    Summarizer::make()
                        ->label($first && $value === null ? __('filament-report-suite::reports.values.total') : null)
                        ->using(fn (): mixed => $value)
                        ->formatStateUsing(fn (mixed $state): ?string => $column->display($state)),
                );
            }
        }

        return $tableColumn;
    }
}
