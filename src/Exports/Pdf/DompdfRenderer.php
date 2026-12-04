<?php

namespace Ssjowowo\FilamentReportSuite\Exports\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Renders PDFs with dompdf (`composer require dompdf/dompdf`).
 */
class DompdfRenderer implements PdfRenderer
{
    public function isAvailable(): bool
    {
        return class_exists(Dompdf::class);
    }

    public function render(string $html, bool $landscape): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('a4', $landscape ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
