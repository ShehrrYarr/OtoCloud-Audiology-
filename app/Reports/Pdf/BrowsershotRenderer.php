<?php

namespace App\Reports\Pdf;

use Spatie\Browsershot\Browsershot;

/** Headless Chrome via Browsershot: the PDF matches the print preview exactly. */
class BrowsershotRenderer implements PdfRenderer
{
    public function render(string $html, string $orientation = 'portrait'): string
    {
        $browser = Browsershot::html($html)
            ->format('A4')
            ->landscape($orientation === 'landscape')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->emulateMedia('print')
            ->timeout((int) config('otocloud.pdf.timeout', 60));

        if ($chrome = config('otocloud.pdf.chrome_path')) {
            $browser->setChromePath($chrome);
        }
        if ($node = config('otocloud.pdf.node_binary')) {
            $browser->setNodeBinary($node);
        }
        if ($npm = config('otocloud.pdf.npm_binary')) {
            $browser->setNpmBinary($npm);
        }
        if (config('otocloud.pdf.no_sandbox')) {
            $browser->noSandbox();
        }

        return $browser->pdf();
    }
}
