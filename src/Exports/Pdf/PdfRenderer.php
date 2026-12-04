<?php

namespace Ssjowowo\FilamentReportSuite\Exports\Pdf;

interface PdfRenderer
{
    /**
     * Whether the renderer's library is installed.
     */
    public function isAvailable(): bool;

    /**
     * Renders HTML to PDF and returns the PDF's contents.
     */
    public function render(string $html, bool $landscape): string;
}
