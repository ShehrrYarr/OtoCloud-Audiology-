<?php

namespace App\Reports;

use App\Diagnostics\Catalog;
use App\Models\Lab;
use App\Models\Patient;

/**
 * The clinical report: page 1 with the written results, then one page for each
 * test done in the session. Its pages depend on the session, so unlike the
 * other templates the layout is built when printing.
 *
 * Paper:
 *  - letterhead: header and footer space left blank for the lab's printed paper
 *  - full:       header and footer printed from Lab settings
 *  - plain:      neither; the content uses the whole page
 *
 * For letterhead and plain paper the clinic sets where the content starts and
 * ends, by dragging two lines in the print preview.
 */
final class ClinicalReport
{
    public const KEY = 'clinical';

    public const PAPERS = [
        'letterhead' => 'Letterhead paper (header and footer left blank)',
        'full' => 'With header and footer',
        'plain' => 'Without header and footer (use the whole page)',
    ];

    public const SIZES = [
        'letter' => 'Letter (8.5 × 11 in)',
        'a4' => 'A4 (210 × 297 mm)',
    ];

    /** Blank space on the clinic's own printed paper, in mm. */
    public const LETTERHEAD_TOP = 45;

    public const LETTERHEAD_BOTTOM = 72;

    /** Blank space on plain paper, in mm. */
    public const PLAIN_MARGIN = 12;

    /** Smallest and largest space above and below the content, in mm. */
    public const MARGIN_RANGE = ['top' => [5, 70], 'bottom' => [5, 90]];

    /** What the results need at least, between the header and footer space. */
    public const MIN_CONTENT = 130;

    /** Width of page 1's text and of the test pages, both centred on the paper. */
    private const TEXT_WIDTH = 165.1;

    private const TEST_WIDTH = 190;

    private const GAP = 2;

    /** The client box, and how low it gets where the paper leaves little room. */
    private const BOX = 29;

    private const LOW_BOX = 15;

    private int $ids = 0;

    private ?Patient $patient = null;

    private float $width;

    private float $height;

    private float $bottom;

    /** Left edge of the test pages. */
    private float $left;

    private function __construct(private string $size, private float $top, float $bottomMargin, private string $paper)
    {
        [$this->width, $this->height] = Layout::size('portrait', $size);
        $this->bottom = $this->height - $bottomMargin;
        $this->left = round(($this->width - self::TEST_WIDTH) / 2, 2);
    }

    /** Paper size of the lab: 'letter' or 'a4'. */
    public static function size(Lab $lab): string
    {
        $size = $lab->setting('reports.paper_size');

        return isset(self::SIZES[$size]) ? $size : 'letter';
    }

    /** The chosen paper, or else the one this lab used last. */
    public static function paper(?string $paper, ?Lab $lab = null): string
    {
        return collect([$paper, $lab?->setting('reports.paper')])->first(fn ($p) => isset(self::PAPERS[$p])) ?? 'letterhead';
    }

    /** The printed header and footer have their own fixed places. */
    public static function hasMovableMargins(string $paper): bool
    {
        return $paper !== 'full';
    }

    /** @return array{0: float, 1: float} what a lab starts with */
    public static function defaultMargins(string $paper): array
    {
        return $paper === 'plain' ? [self::PLAIN_MARGIN, self::PLAIN_MARGIN] : [self::LETTERHEAD_TOP, self::LETTERHEAD_BOTTOM];
    }

    /**
     * Margins as dragged or typed, kept within what the paper allows.
     *
     * @return array{0: float, 1: float}
     */
    public static function fitMargins(Lab $lab, float $top, float $bottom): array
    {
        $clamp = fn (float $mm, string $edge, float $room = INF) => round(max(self::MARGIN_RANGE[$edge][0], min(self::MARGIN_RANGE[$edge][1], $room, $mm)), 1);
        $height = Layout::size('portrait', self::size($lab))[1];
        $top = $clamp($top, 'top');

        return [$top, $clamp($bottom, 'bottom', floor(($height - $top - self::MIN_CONTENT) * 10) / 10)];
    }

    /** @return array{0: float, 1: float} top and bottom margins in mm */
    public static function margins(Lab $lab, string $paper): array
    {
        return match ($paper) {
            'full' => [40, 49],
            'plain' => [
                (float) $lab->setting('reports.plain_top', self::PLAIN_MARGIN),
                (float) $lab->setting('reports.plain_bottom', self::PLAIN_MARGIN),
            ],
            default => [
                (float) $lab->setting('reports.letterhead_top', self::LETTERHEAD_TOP),
                (float) $lab->setting('reports.letterhead_bottom', self::LETTERHEAD_BOTTOM),
            ],
        };
    }

    /** @param  array{0: float, 1: float}|null  $margins  other than the saved ones, while they are being moved */
    public static function layout(ReportContext $ctx, string $paper, ?array $margins = null): array
    {
        [$top, $bottom] = $margins ?? self::margins($ctx->lab, $paper);
        $report = new self(self::size($ctx->lab), $top, $bottom, $paper);
        $report->patient = $ctx->patient;
        $written = new WrittenReport($ctx);

        $pages = [$report->firstPage()];

        if ($ctx->points->isNotEmpty()) {
            $pages[] = $report->audiogramPage();
        }

        $probes = $ctx->tymps->pluck('probe_hz')->map(fn ($hz) => (int) $hz)->unique()->sort()->values();
        // The reflexes share the first tympanogram page if the graphs stay large enough.
        $shared = $probes->isNotEmpty() && $report->tympanogramHeight($probes[0], reflexes: true) >= 70;
        foreach ($probes as $i => $probe) {
            $pages[] = $report->tympanogramPage($probe, reflexes: $i === 0 && $shared && $ctx->reflexes->isNotEmpty());
        }
        if (! $shared && $ctx->reflexes->isNotEmpty()) {
            $pages[] = $report->testPage('ACOUSTIC REFLEXES', fn ($y) => [$report->block('reflexes', $report->left, $y, self::TEST_WIDTH, 28)]);
        }

        if ($abr = $ctx->device->abr()) {
            // One level (as in the quick test) needs only a part of the page.
            $levels = max(array_map(fn ($reading) => count(array_unique(array_map(fn ($trace) => $trace->level, $reading->shown()))), $abr));
            $height = min(150, 46 + 38 * max(1, $levels));
            $pages[] = $report->testPage('AUDITORY BRAINSTEM RESPONSE', fn ($y) => [$report->block('abr_curves', $report->left, $y, self::TEST_WIDTH, min($height, $report->bottom - $y))]);
            if (collect($abr)->contains(fn ($reading) => ! $reading->isQuick())) {
                $rows = max(array_map(fn ($reading) => count($reading->shown()), $abr));
                $pages[] = $report->testPage('AUDITORY BRAINSTEM RESPONSE', fn ($y) => [$report->block('abr_tables', $report->left, $y, self::TEST_WIDTH, $report->bottom - $y)], lowBox: 40 + 2 * 4.4 * $rows > $report->contentHeight());
            }
        }
        if ($ctx->device->printedByEar('oae')) {
            $pages[] = $report->testPage('OTOACOUSTIC EMISSIONS', fn ($y) => [$report->block('teoae_curves', $report->left, $y, self::TEST_WIDTH, min(140, $report->bottom - $y))]);
        }

        foreach (Catalog::keys() as $key) {
            if ($written->isDone($key) && ! in_array($key, WrittenReport::TEXT_ONLY, true)) {
                $pages[] = $report->modulePage($key);
            }
        }

        return ['orientation' => 'portrait', 'size' => $report->size, 'pages' => $pages];
    }

    /** Page 1 as shown on the template card. */
    public static function sample(): array
    {
        return ['orientation' => 'portrait', 'size' => 'letter', 'pages' => [(new self('letter', self::LETTERHEAD_TOP, self::LETTERHEAD_BOTTOM, 'letterhead'))->firstPage()]];
    }

    /** Laid out like the clinic's own Word page. */
    private function firstPage(): array
    {
        $x = round(($this->width - self::TEXT_WIDTH) / 2, 2);
        $name = 12 + (mb_strlen((string) $this->patient?->full_name) > 40 ? 5 : 0);
        $results = $this->top + $name + 3.4;

        return $this->page([
            $this->block('patient_line', $x, $this->top, self::TEXT_WIDTH, $name, ['font_size' => 12]),
            $this->block('written_results', $x, $results, self::TEXT_WIDTH, $this->bottom - $results, ['font_size' => 12]),
        ]);
    }

    private function audiogramPage(): array
    {
        return $this->testPage('PURE TONE AUDIOGRAM', function (float $y) {
            $legend = 18;
            $charts = min(91, $this->bottom - $y - $legend - self::GAP);

            return [
                $this->block('audiogram', $this->left, $y, 93, $charts, ['ear' => 'right']),
                $this->block('audiogram', $this->left + 97, $y, 93, $charts, ['ear' => 'left']),
                $this->block('legend', $this->left, $y + $charts + self::GAP, self::TEST_WIDTH, $legend),
            ];
        });
    }

    /** Height left for the graphs of a tympanogram page. */
    private function tympanogramHeight(int $probe, bool $reflexes): float
    {
        return min(100, $this->contentHeight() - ($reflexes ? 28 + self::GAP : 0) - ($probe === 226 ? 31 + self::GAP : 0));
    }

    private function tympanogramPage(int $probe, bool $reflexes): array
    {
        return $this->testPage('TYMPANOGRAM', function (float $y) use ($probe, $reflexes) {
            $ranges = $probe === 226;   // the reference ranges are for this probe tone
            $charts = $this->tympanogramHeight($probe, $reflexes);
            $blocks = [
                $this->block('tympanogram', $this->left, $y, 93, $charts, ['ear' => 'right', 'probe' => (string) $probe]),
                $this->block('tympanogram', $this->left + 97, $y, 93, $charts, ['ear' => 'left', 'probe' => (string) $probe]),
            ];
            $y += $charts + self::GAP;

            if ($reflexes) {
                $blocks[] = $this->block('reflexes', $this->left, $y, self::TEST_WIDTH, 28);
                $y += 28 + self::GAP;
            }
            if ($ranges) {
                $blocks[] = $this->block('tymp_ranges', $this->left + 32.5, $y, 125, 31);
            }

            return $blocks;
        });
    }

    private function modulePage(string $key): array
    {
        $module = Catalog::get($key);

        return $this->testPage(mb_strtoupper($module['label']), function (float $y) use ($key, $module) {
            $space = $this->bottom - $y;

            return [$this->block($key, $this->left, $y, self::TEST_WIDTH, isset($module['chart']) ? min(150, $space) : $space, ['show_title' => false, 'font_size' => 9])];
        });
    }

    private function boxHeight(bool $low = false): float
    {
        return $low || $this->bottom - $this->top < 150 ? self::LOW_BOX : self::BOX;
    }

    /** What a test page has left below the client box and the title. */
    private function contentHeight(): float
    {
        return $this->bottom - $this->top - $this->boxHeight() - 12;
    }

    /**
     * @param  callable(float): array  $content  blocks from the given height down
     * @param  bool  $lowBox  for tables that need the height more than the client box does
     */
    private function testPage(string $title, callable $content, bool $lowBox = false): array
    {
        $box = $this->boxHeight($lowBox);
        // Wider for long names, and where the box has two columns.
        $longest = max(mb_strlen((string) $this->patient?->first_name), mb_strlen((string) $this->patient?->last_name));
        $width = $box === (float) self::LOW_BOX ? 150 : ($longest > 26 ? 130 : 84);
        $y = $this->top + $box - 15;

        return $this->page([
            $this->block('client', ($this->width - $width) / 2, $this->top, $width, $box, ['style' => 'box', 'font_size' => $longest > 45 ? 9 : 11]),
            // Centred on the page, with the date to its right.
            $this->block('title', $this->left + 55, $y + 17, 80, 8, ['text' => $title, 'align' => 'center', ...(mb_strlen($title) > 24 ? ['font_size' => 12.5] : [])]),
            $this->block('date', $this->left + 135, $y + 18, 55, 6, ['label' => '', 'format' => 'long']),
            ...$content($y + 27),
        ]);
    }

    private function page(array $blocks): array
    {
        $frame = $this->paper !== 'full' ? [] : [
            $this->block('clinic', $this->left, 10, 130, 22),
            $this->block('logo', $this->left + 140, 8, 50, 25),
            $this->block('line', $this->left, 34, self::TEST_WIDTH, 2),
            $this->block('signature', $this->left + 130, $this->height - 46, 60, 32),
            $this->block('page_number', $this->left + 140, $this->height - 10, 50, 5),
        ];

        return ['blocks' => [...$frame, ...$blocks]];
    }

    private function block(string $type, float $x, float $y, float $w, float $h, array $options = []): array
    {
        return ['id' => 'c'.(++$this->ids), 'type' => $type, 'x' => round($x, 2), 'y' => round($y, 2), 'w' => round($w, 2), 'h' => round($h, 2), 'options' => $options];
    }
}
