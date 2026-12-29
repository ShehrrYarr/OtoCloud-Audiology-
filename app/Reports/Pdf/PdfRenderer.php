<?php

namespace App\Reports\Pdf;

interface PdfRenderer
{
    /** Render a complete HTML document to PDF bytes. */
    public function render(string $html, string $orientation = 'portrait', string $size = 'a4'): string;
}
