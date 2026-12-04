<?php

namespace Ssjowowo\FilamentReportSuite\Exports;

enum ExportFormat: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';
    case Pdf = 'pdf';

    public function getLabel(): string
    {
        return __("filament-report-suite::reports.export.formats.{$this->value}");
    }
}
