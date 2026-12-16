<?php

namespace App\Services\Reports\Pdf;

/**
 * Tests: records the HTML and returns a minimal PDF-looking body.
 */
class FakePdfRenderer implements PdfRenderer
{
    /** @var array<int, string> */
    public array $rendered = [];

    public function render(string $html): string
    {
        $this->rendered[] = $html;

        return "%PDF-1.4\n% fake report\n".strlen($html)."\n%%EOF\n";
    }

    public function lastHtml(): ?string
    {
        return $this->rendered === [] ? null : $this->rendered[array_key_last($this->rendered)];
    }
}
