<?php

namespace App\Charts;

use App\Audiology\TympCurve;
use App\Audiology\TympRanges;
use App\Models\TympanometryRecord;

/**
 * Server-side SVG tympanogram in the Diagnostic Suite "Tymp 226 Hz" layout:
 * pressure -600 … +400 daPa across, compliance -0.5 … 3.4 ml up, a solid
 * line at 0 daPa, the measured/generated trace, and the ear-canal volume
 * shown as a bar at the right.
 */
class TympanogramChart
{
    private const W = 460;

    private const H = 430;

    private const LEFT = 40;

    private const RIGHT = 40;

    private const TOP = 30;

    private const BOTTOM = 36;

    public const MIN_P = -600;

    public const MAX_P = 400;

    public const MIN_ML = -0.5;

    public const MAX_ML = 3.4;

    private const VOLUME_BAR_P = 330;

    /** Room around the plot on paper, where the graph fills its frame like on the clinic's own report. */
    private const PAPER = ['left' => 26, 'right' => 26, 'top' => 24, 'bottom' => 31];

    /** Width of the drawing on paper for a height of H: never narrower than on the screen, never stretched flat. */
    private const PAPER_WIDTH = [self::W, 720];

    private float $width = self::W;

    /** @var array{left: int, right: int, top: int, bottom: int} */
    private array $margin = ['left' => self::LEFT, 'right' => self::RIGHT, 'top' => self::TOP, 'bottom' => self::BOTTOM];

    /**
     * @param  'right'|'left'  $side
     * @param  array{id?: string, normative_box?: bool, age?: ?int, tinted?: bool, ink?: Ink|null, aspect?: float}  $options  'age': in years on the day of the test, for the normal box; 'ink': drawn for paper; 'aspect': width / height of the place it is printed in
     */
    public function __construct(
        private string $side,
        private ?TympanometryRecord $record = null,
        private array $options = [],
    ) {
        if ($options['ink'] ?? null) {
            $this->margin = self::PAPER;
            $this->width = round(max(self::PAPER_WIDTH[0], min(self::PAPER_WIDTH[1], self::H * ($options['aspect'] ?? 0))), 1);
        }
    }

    public static function geometry(): array
    {
        return [
            'width' => self::W, 'height' => self::H, 'left' => self::LEFT, 'top' => self::TOP,
            'plotWidth' => self::W - self::LEFT - self::RIGHT, 'plotHeight' => self::H - self::TOP - self::BOTTOM,
            'minP' => self::MIN_P, 'maxP' => self::MAX_P, 'minMl' => self::MIN_ML, 'maxMl' => self::MAX_ML,
        ];
    }

    public function x(float $daPa): float
    {
        $plotWidth = $this->width - $this->margin['left'] - $this->margin['right'];

        return round($this->margin['left'] + ($daPa - self::MIN_P) / (self::MAX_P - self::MIN_P) * $plotWidth, 2);
    }

    public function y(float $ml): float
    {
        $plotHeight = self::H - $this->margin['top'] - $this->margin['bottom'];

        return round($this->margin['top'] + (self::MAX_ML - $ml) / (self::MAX_ML - self::MIN_ML) * $plotHeight, 2);
    }

    /** @return list<array{0: int|float, 1: float}> */
    public function curve(): array
    {
        if (! $this->record) {
            return [];
        }

        return $this->record->curve_points_json
            ?: TympCurve::generate(
                $this->record->pressure_dapa,
                $this->record->compliance_ml !== null ? (float) $this->record->compliance_ml : null,
                $this->record->gradient_dapa,
            );
    }

    public function render(): string
    {
        $id = $this->options['id'] ?? 'tymp-'.$this->side;
        $color = $this->side === 'right' ? AudiogramChart::COLORS['right'] : AudiogramChart::COLORS['left'];
        $tint = $this->side === 'right' ? '#f8c9cc' : '#cfd6fb';
        $left = $this->margin['left'];
        $top = $this->margin['top'];
        $right = $this->width - $this->margin['right'];
        $bottom = self::H - $this->margin['bottom'];
        $pw = $right - $left;
        $ph = $bottom - $top;
        $w = $this->width;
        $h = self::H;
        $out = [];
        /** @var Ink|null $ink */
        $ink = $this->options['ink'] ?? null;
        // On paper like the clinic's own report: no frame around the plot, an even dark grid.
        [$gridLine, $gridDash] = $ink ? ['#777', ''] : ['#bdbdbd', ' stroke-dasharray="2 3"'];
        $size = $ink ? 15 : 12;

        $out[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$w} {$h}\" class=\"oto-tympanogram\" role=\"img\" aria-label=\"".ucfirst($this->side).' ear tympanogram" font-family="Arial, Helvetica, sans-serif">';
        if (! $ink) {
            $out[] = "<defs><linearGradient id=\"{$id}-bg\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\"><stop offset=\"0\" stop-color=\"#ffffff\"/><stop offset=\"1\" stop-color=\"{$tint}\" stop-opacity=\"".(($this->options['tinted'] ?? true) ? '0.75' : '0').'"/></linearGradient></defs>';
        }
        $out[] = "<rect x=\"{$left}\" y=\"{$top}\" width=\"{$pw}\" height=\"{$ph}\" fill=\"".($ink ? '#fff' : "url(#{$id}-bg)")."\" stroke=\"".($ink ? 'none' : '#3d3d3d')."\" stroke-width=\"1.2\"/>";

        // Horizontal grid at whole ml, labelled on both sides like the Diagnostic Suite.
        foreach ([0, 1, 2, 3] as $ml) {
            $y = $this->y($ml);
            $stroke = $ml === 0 ? '#3d3d3d' : $gridLine;
            $out[] = "<line x1=\"{$left}\" y1=\"{$y}\" x2=\"{$right}\" y2=\"{$y}\" stroke=\"{$stroke}\" stroke-width=\"".($ml === 0 ? 1.1 : 0.8).'"/>';
            $out[] = '<text x="'.($left - 8).'" y="'.($y + 4)."\" text-anchor=\"end\" font-size=\"{$size}\" fill=\"#222\">{$ml}</text>";
            $out[] = '<text x="'.($right + 8).'" y="'.($y + 4)."\" font-size=\"{$size}\" fill=\"#222\">{$ml}</text>";
        }

        foreach ([-300, 300] as $p) {
            $x = $this->x($p);
            $out[] = "<line x1=\"{$x}\" y1=\"{$top}\" x2=\"{$x}\" y2=\"{$bottom}\" stroke=\"".($ink ? $gridLine : '#9e9e9e')."\" stroke-width=\"0.8\"{$gridDash}/>";
        }
        $x0 = $this->x(0);
        $out[] = "<line x1=\"{$x0}\" y1=\"{$top}\" x2=\"{$x0}\" y2=\"{$bottom}\" stroke=\"#3d3d3d\" stroke-width=\"1.1\"/>";

        $out[] = '<text x="'.($ink ? $left - 8 : $left).'" y="'.($bottom + 18).'" text-anchor="'.($ink ? 'start' : 'middle').'" font-size="'.$size.'" fill="#222">-600</text>';
        $out[] = '<text x="'.$this->x(-300).'" y="'.($bottom + 18).'" text-anchor="middle" font-size="'.$size.'" fill="#222">-300</text>';
        $out[] = '<text x="'.$this->x(300).'" y="'.($bottom + 18).'" text-anchor="middle" font-size="'.$size.'" fill="#222">300 daPa</text>';
        $out[] = '<text x="'.($left - 8).'" y="'.($top - 10).'" font-size="'.$size.'" fill="#222">ml</text>';
        $out[] = '<text x="'.($right - 4).'" y="'.($top - 10).'" font-size="'.$size.'" fill="#222">ml</text>';

        if ($this->options['normative_box'] ?? true) {
            ['pressure' => [$p1, $p2], 'compliance' => [$c1, $c2]] = TympRanges::normal($this->options['age'] ?? null);
            $bx = $this->x($p1);
            $by = $this->y($c2);
            $bw = $this->x($p2) - $bx;
            $bh = $this->y($c1) - $by;
            $out[] = "<rect x=\"{$bx}\" y=\"{$by}\" width=\"{$bw}\" height=\"{$bh}\" fill=\"none\" stroke=\"#555\" stroke-width=\"1\" stroke-dasharray=\"4 3\"><title>Normal range (Type A)</title></rect>";
        }

        $curve = $this->curve();
        if ($curve !== []) {
            $points = collect($curve)->map(fn ($p) => $this->x($p[0]).','.$this->y($p[1]))->implode(' ');
            $peak = $this->record?->pressure_dapa !== null && $this->record?->compliance_ml !== null
                ? "<title>Peak: {$this->record->pressure_dapa} daPa, {$this->record->compliance_ml} ml</title>"
                : '';
            $out[] = "<polyline points=\"{$points}\" fill=\"none\" stroke=\"{$color}\" stroke-width=\"1.6\" stroke-linejoin=\"round\">{$peak}</polyline>";
        }

        // On paper the volume is written below the graph instead of this dark bar.
        if (! $ink && $this->record?->volume_ml !== null) {
            $vx = $this->x(self::VOLUME_BAR_P) - 6;
            $vy = $this->y((float) $this->record->volume_ml);
            $vh = max(0, $this->y(0) - $vy);
            $out[] = "<rect x=\"{$vx}\" y=\"{$vy}\" width=\"12\" height=\"{$vh}\" fill=\"{$color}\"><title>Ear canal volume {$this->record->volume_ml} ml</title></rect>";
        }

        $out[] = '</svg>';

        return $ink?->finish(implode('', $out)) ?? implode('', $out);
    }
}
