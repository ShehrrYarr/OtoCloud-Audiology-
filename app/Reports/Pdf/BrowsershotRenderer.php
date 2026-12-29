<?php

namespace App\Reports\Pdf;

use Spatie\Browsershot\Browsershot;

/** Headless Chrome via Browsershot: the PDF matches the print preview exactly. */
class BrowsershotRenderer implements PdfRenderer
{
    public function render(string $html, string $orientation = 'portrait', string $size = 'a4'): string
    {
        return self::configure(Browsershot::html($html))
            // The page has its fonts and has split long results over its pages.
            ->waitForFunction('window.otoReady === true', timeout: 20000)
            ->format($size === 'letter' ? 'Letter' : 'A4')
            ->landscape($orientation === 'landscape')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->emulateMedia('print')
            ->pdf();
    }

    /** Applies the Chrome/Node settings from config/otocloud.php. */
    public static function configure(Browsershot $browser): Browsershot
    {
        $browser->timeout((int) config('otocloud.pdf.timeout', 60));
        // Without this, Linux rounds letters to whole pixels and small text gets uneven gaps.
        $browser->addChromiumArguments(['font-render-hinting' => 'none']);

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

        return $browser;
    }
}
