<?php

namespace App\Reports;

use App\Diagnostics\Catalog;
use App\Models\Lab;

/**
 * The clinical report: page 1 with the written results, then one page for each
 * test done in the session. Its pages depend on the session, so unlike the
 * other templates the layout is built when printing.
 *
 * Paper:
 *  - letterhead: header and footer space left blank for the lab's printed paper
 *  - full:       header and footer printed from Lab settings
 *  - plain:      neither; the content uses the whole page
 */
final class ClinicalReport
{
    public const KEY = 'clinical';

    public const PAPERS = [
        'letterhead' => 'Letterhead paper (header and footer left blank)',
        'full' => 'With header and footer',
        'plain' => 'Without header and footer (use the whole page)',
    ];

    /** Blank space on the clinic's own printed paper, in mm. */
    public const LETTERHEAD_TOP = 48;

    public const LETTERHEAD_BOTTOM = 72;

    private const GAP = 2;

    private int $ids = 0;

    private function __construct(private float $top, private float $bottom, private string $paper) {}

    public static function paper(?string $paper): string
    {
        return isset(self::PAPERS[$paper]) ? $paper : 'letterhead';
    }

    /** @return array{0: float, 1: float} top and bottom margins in mm */
    public static function margins(Lab $lab, string $paper): array
    {
        return match ($paper) {
            'full' => [37, 49],
            'plain' => [12, 12],
            default => [
                (float) $lab->setting('reports.letterhead_top', self::LETTERHEAD_TOP),
                (float) $lab->setting('reports.letterhead_bottom', self::LETTERHEAD_BOTTOM),
            ],
        };
    }

    public static function layout(ReportContext $ctx, string $paper): array
    {
        [$top, $bottom] = self::margins($ctx->lab, $paper);
        $report = new self($top, 297 - $bottom, $paper);
        $written = new WrittenReport($ctx);

        $pages = [$report->firstPage()];

        if ($ctx->points->isNotEmpty()) {
            $pages[] = $report->audiogramPage();
        }

        $probes = $ctx->tymps->pluck('probe_hz')->map(fn ($hz) => (int) $hz)->unique()->sort()->values();
        foreach ($probes as $i => $probe) {
            $pages[] = $report->tympanogramPage($probe, reflexes: $i === 0 && $ctx->reflexes->isNotEmpty());
        }
        if ($probes->isEmpty() && $ctx->reflexes->isNotEmpty()) {
            $pages[] = $report->testPage('ACOUSTIC REFLEXES', fn ($y) => [$report->block('reflexes', 10, $y, 190, 28)]);
        }

        foreach (Catalog::keys() as $key) {
            $done = $key === 'video_otoscopy'
                ? ! empty($ctx->module($key)['images'])   // findings without pictures are on page 1
                : $written->isDone($key);

            if ($done && ! in_array($key, WrittenReport::TEXT_ONLY, true)) {
                $pages[] = $report->modulePage($key);
            }
        }

        return ['orientation' => 'portrait', 'pages' => $pages];
    }

    /** Page 1 as shown on the template card. */
    public static function sample(): array
    {
        return ['orientation' => 'portrait', 'pages' => [(new self(self::LETTERHEAD_TOP, 297 - self::LETTERHEAD_BOTTOM, 'letterhead'))->firstPage()]];
    }

    private function firstPage(): array
    {
        $y = $this->top;

        return $this->page([
            $this->block('patient_line', 15, $y, 180, 21),
            $this->block('written_results', 15, $y + 21 + self::GAP, 180, $this->bottom - $y - 21 - self::GAP),
        ]);
    }

    private function audiogramPage(): array
    {
        return $this->testPage('PURE TONE AUDIOGRAM', function (float $y) {
            $charts = min(96, $this->bottom - $y - 8 - 22 - 2 * self::GAP);

            return [
                $this->block('audiogram', 10, $y, 93, $charts, ['ear' => 'right']),
                $this->block('audiogram', 107, $y, 93, $charts, ['ear' => 'left']),
                $this->block('pta', 10, $y + $charts + self::GAP, 190, 8),
                $this->block('legend', 10, $y + $charts + 8 + 2 * self::GAP, 190, 22),
            ];
        });
    }

    private function tympanogramPage(int $probe, bool $reflexes): array
    {
        return $this->testPage('TYMPANOGRAM', function (float $y) use ($probe, $reflexes) {
            $ranges = $probe === 226;   // the reference ranges are for this probe tone
            $charts = min(100, $this->bottom - $y - ($reflexes ? 28 + self::GAP : 0) - ($ranges ? 31 + self::GAP : 0));
            $blocks = [
                $this->block('tympanogram', 10, $y, 93, $charts, ['ear' => 'right', 'probe' => (string) $probe]),
                $this->block('tympanogram', 107, $y, 93, $charts, ['ear' => 'left', 'probe' => (string) $probe]),
            ];
            $y += $charts + self::GAP;

            if ($reflexes) {
                $blocks[] = $this->block('reflexes', 10, $y, 190, 28);
                $y += 28 + self::GAP;
            }
            if ($ranges) {
                $blocks[] = $this->block('tymp_ranges', 42.5, $y, 125, 31);
            }

            return $blocks;
        });
    }

    private function modulePage(string $key): array
    {
        $module = Catalog::get($key);

        return $this->testPage(mb_strtoupper($module['label']), function (float $y) use ($key, $module) {
            $space = $this->bottom - $y;

            return [$this->block($key, 10, $y, 190, isset($module['chart']) ? min(150, $space) : $space, ['show_title' => false, 'font_size' => 9])];
        });
    }

    /** @param  callable(float): array  $content  blocks from the given height down */
    private function testPage(string $title, callable $content): array
    {
        $y = $this->top;

        return $this->page([
            $this->block('client', 10, $y, 190, 15),
            $this->block('title', 10, $y + 17, 110, 8, ['text' => $title]),
            $this->block('date', 120, $y + 18, 80, 6, ['label' => '', 'format' => 'long']),
            ...$content($y + 27),
        ]);
    }

    private function page(array $blocks): array
    {
        $frame = $this->paper !== 'full' ? [] : [
            $this->block('clinic', 10, 10, 130, 22),
            $this->block('logo', 150, 8, 50, 25),
            $this->block('line', 10, 34, 190, 2),
            $this->block('signature', 140, 251, 60, 32),
            $this->block('page_number', 150, 287, 50, 5),
        ];

        return ['blocks' => [...$frame, ...$blocks]];
    }

    private function block(string $type, float $x, float $y, float $w, float $h, array $options = []): array
    {
        return ['id' => 'c'.(++$this->ids), 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'options' => $options];
    }
}
