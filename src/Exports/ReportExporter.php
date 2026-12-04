<?php

namespace Ssjowowo\FilamentReportSuite\Exports;

use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Ssjowowo\FilamentReportSuite\Exports\Pdf\DompdfRenderer;
use Ssjowowo\FilamentReportSuite\Exports\Pdf\PdfRenderer;
use Ssjowowo\FilamentReportSuite\Query\ReportResult;
use Ssjowowo\FilamentReportSuite\Query\ResultColumn;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Writes a report's results to CSV or XLSX, reading the rows in chunks.
 */
class ReportExporter
{
    public function download(ReportResult $report, ExportFormat $format, string $name, ?string $description = null): StreamedResponse|BinaryFileResponse
    {
        $filename = Str::slug($name ?: 'report').'-'.now()->format('Y-m-d-His').'.'.$format->value;

        return match ($format) {
            ExportFormat::Csv => response()->streamDownload(
                fn () => $this->writeCsv($report, 'php://output'),
                $filename,
                ['Content-Type' => 'text/csv; charset=UTF-8'],
            ),
            ExportFormat::Xlsx => response()
                ->download($this->writeXlsx($report, $this->temporaryPath('xlsx')), $filename)
                ->deleteFileAfterSend(),
            ExportFormat::Pdf => response()->streamDownload(
                function () use ($report, $name, $description): void {
                    echo $this->renderPdf($report, $name, $description);
                },
                $filename,
                ['Content-Type' => 'application/pdf'],
            ),
        };
    }

    /**
     * The formats that can be exported, leaving out PDF when no PDF library is installed.
     *
     * @return list<ExportFormat>
     */
    public function availableFormats(): array
    {
        $formats = [ExportFormat::Csv, ExportFormat::Xlsx];

        if ($this->pdfRenderer()->isAvailable()) {
            $formats[] = ExportFormat::Pdf;
        }

        return $formats;
    }

    public function renderPdf(ReportResult $report, string $name, ?string $description = null): string
    {
        $columns = $report->columns();
        $maxRows = max(1, (int) config('filament-report-suite.pdf.max_rows', 2000));
        $rows = [];

        foreach ($report->rows($maxRows) as $row) {
            $rows[] = array_map(fn (ResultColumn $column): array => [
                'value' => $column->display($row[$column->alias] ?? null),
                'color' => $column->color($row[$column->alias] ?? null)?->hex(),
            ], $columns);
        }

        $totals = $report->totals();

        $html = view('filament-report-suite::pdf', [
            'name' => $name,
            'description' => $description,
            'generatedAt' => now()->translatedFormat((string) config('filament-report-suite.formats.datetime', 'j M Y H:i')),
            'columns' => $columns,
            'rows' => $rows,
            'totalRows' => count($rows) < $maxRows ? count($rows) : $report->count(),
            'totals' => $totals === null ? null : array_map(fn (ResultColumn $column): ?string => $column->display($totals[$column->alias] ?? null), $columns),
        ])->render();

        return $this->pdfRenderer()->render($html, landscape: count($columns) > 6);
    }

    protected function pdfRenderer(): PdfRenderer
    {
        return app(config('filament-report-suite.pdf.renderer', DompdfRenderer::class));
    }

    /**
     * Writes the report as CSV to a path or stream, with a byte order mark so that Excel reads it as UTF-8.
     */
    public function writeCsv(ReportResult $report, string $path): string
    {
        $handle = fopen($path, 'w');

        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, $this->headings($report), escape: '');

        foreach ($this->rows($report) as $row) {
            fputcsv($handle, $row, escape: '');
        }

        fclose($handle);

        return $path;
    }

    public function writeXlsx(ReportResult $report, string $path): string
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        $writer->addRow(Row::fromValues($this->headings($report), (new Style)->setFontBold()));

        foreach ($this->rows($report) as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }

    /**
     * @return list<string>
     */
    protected function headings(ReportResult $report): array
    {
        return array_map(fn (ResultColumn $column): string => $column->label, $report->columns());
    }

    /**
     * The report's rows, followed by its totals when it has any.
     *
     * @return iterable<list<string|int|float|null>>
     */
    protected function rows(ReportResult $report): iterable
    {
        $columns = $report->columns();

        foreach ($report->rows() as $row) {
            yield array_map(fn (ResultColumn $column): string|int|float|null => $column->formatForExport($row[$column->alias] ?? null), $columns);
        }

        $totals = $report->totals();

        if ($totals === null) {
            return;
        }

        $values = array_map(fn (ResultColumn $column): string|int|float|null => $column->formatForExport($totals[$column->alias] ?? null), $columns);

        if ($values !== [] && $values[0] === null) {
            $values[0] = __('filament-report-suite::reports.values.total');
        }

        yield $values;
    }

    protected function temporaryPath(string $extension): string
    {
        return sys_get_temp_dir().DIRECTORY_SEPARATOR.'report-suite-'.Str::random(16).'.'.$extension;
    }
}
