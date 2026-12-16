<?php

namespace App\Services\Reports\Pdf;

/**
 * HTML → PDF. Implementations must not run JavaScript and must not load
 * anything but data: URIs (the report embeds its fonts and logo).
 */
interface PdfRenderer
{
    /**
     * @return string the PDF bytes
     *
     * @throws PdfRenderException
     */
    public function render(string $html): string;
}
