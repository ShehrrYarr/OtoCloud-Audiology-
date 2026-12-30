<?php

namespace App\Reports\Pdf;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * PDFs on a clinic's laptop: Microsoft Edge prints the same page that the website prints
 * through Chrome. The paper size and direction come from the page's own @page rule.
 */
class EdgeRenderer implements PdfRenderer
{
    public function render(string $html, string $orientation = 'portrait', string $size = 'a4'): string
    {
        $dir = storage_path('app/private/pdf/'.Str::random(12));
        File::ensureDirectoryExists($dir);

        try {
            File::put($dir.'/report.html', $html);
            Process::timeout((int) config('otocloud.pdf.timeout', 60))->run([
                $this->edge(), '--headless=new', '--disable-gpu', '--no-first-run', '--disable-extensions',
                '--user-data-dir='.$dir.'/profile', '--no-pdf-header-footer',
                // Lets the page finish loading its fonts and splitting long results over pages.
                '--virtual-time-budget=15000', '--print-to-pdf='.$dir.'/report.pdf',
                'file:///'.str_replace([DIRECTORY_SEPARATOR, ' '], ['/', '%20'], $dir).'/report.html',
            ]);

            return File::exists($dir.'/report.pdf') ? File::get($dir.'/report.pdf')
                : throw new RuntimeException('Microsoft Edge did not make the PDF.');
        } finally {
            // Edge may hold its profile for a moment longer; what is left goes with the next report.
            rescue(fn () => File::deleteDirectory($dir), report: false);
            $this->sweep();
        }
    }

    private function edge(): string
    {
        $found = collect([
            config('otocloud.pdf.edge_path'),
            getenv('ProgramFiles(x86)').'\Microsoft\Edge\Application\msedge.exe',
            getenv('ProgramFiles').'\Microsoft\Edge\Application\msedge.exe',
            getenv('LOCALAPPDATA').'\Microsoft\Edge\Application\msedge.exe',
            getenv('ProgramFiles').'\Google\Chrome\Application\chrome.exe',
        ])->first(fn ($path) => $path && is_file($path));

        return $found ?? throw new RuntimeException('Microsoft Edge was not found on this laptop.');
    }

    /** Reports hold patient data, so nothing may stay behind in the working folder. */
    private function sweep(): void
    {
        foreach (File::directories(storage_path('app/private/pdf')) as $old) {
            if (File::lastModified($old) < time() - 300) {
                rescue(fn () => File::deleteDirectory($old), report: false);
            }
        }
    }
}
