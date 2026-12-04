<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas;

use Ssjowowo\FilamentReportSuite\Definition\InvalidReportDefinition;
use Ssjowowo\FilamentReportSuite\Query\ReportCompiler;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;

/**
 * The first few rows of the report being built, for the builder's preview step.
 */
final readonly class ReportPreview
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<string|null>>  $rows
     * @param  list<bool>  $numeric  Whether each column holds numbers, to align them.
     * @param  list<string|null>|null  $totals
     */
    public function __construct(
        public array $headings = [],
        public array $rows = [],
        public int $total = 0,
        public ?string $error = null,
        public array $numeric = [],
        public ?array $totals = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromFormData(array $data): self
    {
        try {
            return self::fromResult(app(ReportCompiler::class)->compile(ReportFormData::toDefinition($data)));
        } catch (InvalidReportDefinition $exception) {
            return new self(error: $exception->getMessage());
        }
    }

    public static function fromResult(ReportResult $result): self
    {
        $columns = $result->columns();
        $rows = [];

        foreach ($result->rows((int) config('filament-report-suite.preview_rows', 10)) as $row) {
            $rows[] = array_map(fn (ResultColumn $column): ?string => $column->display($row[$column->alias] ?? null), $columns);
        }

        $totals = $result->totals();

        return new self(
            headings: array_map(fn (ResultColumn $column): string => $column->label, $columns),
            rows: $rows,
            total: $result->count(),
            numeric: array_map(fn (ResultColumn $column): bool => $column->isNumeric(), $columns),
            totals: $totals === null ? null : array_map(fn (ResultColumn $column): ?string => $column->display($totals[$column->alias] ?? null), $columns),
        );
    }
}
