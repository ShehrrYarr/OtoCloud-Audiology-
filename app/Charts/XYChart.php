<?php

namespace App\Charts;

/**
 * Small SVG line chart for the extended tests: speech (performance-intensity)
 * graph, DP-gram and REM curves. Linear or logarithmic (frequency) x axis.
 *
 * Series: ['label', 'color', 'points' => [[x, y], …], 'dash' => '4 3', 'marker' => 'circle'|'x'|'square'|'none', 'area_to' => y]
 */
class XYChart
{
    private const W = 460;

    private const H = 300;

    private const LEFT = 44;

    private const RIGHT = 12;

    private const TOP = 16;

    private const BOTTOM = 34;

    /**
     * @param  array{x: array{min: float, max: float, log?: bool, ticks: array<int|float, string>, label?: string}, y: array{min: float, max: float, step: float, label?: string, invert?: bool}}  $axes
     * @param  list<array>  $series
     */
    public function __construct(
        private array $axes,
        private array $series,
        private array $options = [],
    ) {}

    /** The same graph drawn for paper. */
    public function forPaper(Ink $ink): self
    {
        $copy = clone $this;
        $copy->options['ink'] = $ink;
        if ($ink === Ink::Black && count($this->series) > 1) {
            // Without colours, lines are told apart by their dashes.
            $dashes = [null, '10 3', '8 3 2 3', '5 5', '12 3 2 3 2 3'];
            foreach ($copy->series as $i => $series) {
                if (! isset($series['dash'])) {
                    $copy->series[$i]['dash'] = array_shift($dashes);
                }
            }
        }

        return $copy;
    }

    public function x(float $value): float
    {
        $axis = $this->axes['x'];
        $log = $axis['log'] ?? false;
        $min = $log ? log($axis['min'], 2) : $axis['min'];
        $max = $log ? log($axis['max'], 2) : $axis['max'];
        $v = $log ? log(max($value, 1), 2) : $value;

        return round(self::LEFT + ($v - $min) / ($max - $min) * (self::W - self::LEFT - self::RIGHT), 2);
    }

    public function y(float $value): float
    {
        $axis = $this->axes['y'];
        $ratio = ($value - $axis['min']) / ($axis['max'] - $axis['min']);
        if ($axis['invert'] ?? false) {
            $ratio = 1 - $ratio;
        }

        return round(self::H - self::BOTTOM - $ratio * (self::H - self::TOP - self::BOTTOM), 2);
    }

    public function render(): string
    {
        $w = self::W;
        $h = self::H;
        $left = self::LEFT;
        $right = $w - self::RIGHT;
        $top = self::TOP;
        $bottom = $h - self::BOTTOM;
        $label = e($this->options['title'] ?? 'Chart');
        $out = [];

        $out[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$w} {$h}\" class=\"oto-xychart\" role=\"img\" aria-label=\"{$label}\" font-family=\"Arial, Helvetica, sans-serif\">";
        $out[] = "<rect x=\"{$left}\" y=\"{$top}\" width=\"".($right - $left).'" height="'.($bottom - $top).'" fill="#fff" stroke="#3d3d3d" stroke-width="1.1"/>';

        // Horizontal grid + y labels
        $y = $this->axes['y'];
        for ($v = $y['min']; $v <= $y['max'] + 1e-9; $v += $y['step']) {
            $py = $this->y($v);
            $out[] = "<line x1=\"{$left}\" y1=\"{$py}\" x2=\"{$right}\" y2=\"{$py}\" stroke=\"#d5d5d5\" stroke-width=\"0.7\"/>";
            $out[] = '<text x="'.($left - 6).'" y="'.($py + 4).'" text-anchor="end" font-size="11" fill="#333">'.(float) $v.'</text>';
        }

        // Vertical grid + x labels
        foreach ($this->axes['x']['ticks'] as $value => $text) {
            $px = $this->x((float) $value);
            $out[] = "<line x1=\"{$px}\" y1=\"{$top}\" x2=\"{$px}\" y2=\"{$bottom}\" stroke=\"#d5d5d5\" stroke-width=\"0.7\"/>";
            $out[] = "<text x=\"{$px}\" y=\"".($bottom + 15).'" text-anchor="middle" font-size="11" fill="#333">'.e($text).'</text>';
        }

        if ($xLabel = $this->axes['x']['label'] ?? null) {
            $out[] = '<text x="'.$right.'" y="'.($h - 3).'" text-anchor="end" font-size="10" fill="#555">'.e($xLabel).'</text>';
        }
        if ($yLabel = $this->axes['y']['label'] ?? null) {
            $out[] = '<text x="4" y="'.($top - 4).'" font-size="10" fill="#555">'.e($yLabel).'</text>';
        }

        foreach ($this->series as $series) {
            $points = collect($series['points'] ?? [])
                ->filter(fn ($p) => is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null))
                ->sortBy(fn ($p) => (float) $p[0])
                ->values();

            if ($points->isEmpty()) {
                continue;
            }

            $color = $series['color'] ?? '#333';
            $coords = $points->map(fn ($p) => $this->x((float) $p[0]).','.$this->y((float) $p[1]));

            if (isset($series['area_to'])) {
                $base = $this->y((float) $series['area_to']);
                $first = $this->x((float) $points->first()[0]);
                $last = $this->x((float) $points->last()[0]);
                $out[] = "<polygon points=\"{$first},{$base} ".$coords->implode(' ')." {$last},{$base}\" fill=\"{$color}\" fill-opacity=\"".(isset($this->options['ink']) ? 0 : 0.18)."\" stroke=\"none\"/>";
            }

            if ($points->count() > 1 && ($series['line'] ?? true)) {
                $dash = isset($series['dash']) ? " stroke-dasharray=\"{$series['dash']}\"" : '';
                $out[] = '<polyline points="'.$coords->implode(' ')."\" fill=\"none\" stroke=\"{$color}\" stroke-width=\"".($series['width'] ?? 1.6)."\"{$dash}/>";
            }

            foreach ($points as $p) {
                $out[] = $this->marker($series['marker'] ?? 'circle', $this->x((float) $p[0]), $this->y((float) $p[1]), $color);
            }
        }

        $out[] = $this->legend();
        $out[] = '</svg>';

        $drawing = implode("\n", array_filter($out));

        return isset($this->options['ink']) ? $this->options['ink']->finish(str_replace('#d5d5d5', '#999', $drawing)) : $drawing;
    }

    private function marker(string $type, float $x, float $y, string $color): string
    {
        return match ($type) {
            'none' => '',
            'x' => "<path d=\"M".($x - 4).' '.($y - 4).' L'.($x + 4).' '.($y + 4).' M'.($x + 4).' '.($y - 4).' L'.($x - 4).' '.($y + 4)."\" stroke=\"{$color}\" stroke-width=\"1.6\"/>",
            'square' => '<rect x="'.($x - 3.5).'" y="'.($y - 3.5)."\" width=\"7\" height=\"7\" fill=\"#fff\" stroke=\"{$color}\" stroke-width=\"1.5\"/>",
            'dot' => "<circle cx=\"{$x}\" cy=\"{$y}\" r=\"2.2\" fill=\"{$color}\"/>",
            default => "<circle cx=\"{$x}\" cy=\"{$y}\" r=\"4\" fill=\"#fff\" stroke=\"{$color}\" stroke-width=\"1.6\"/>",
        };
    }

    private function legend(): string
    {
        $items = collect($this->series)->filter(fn ($s) => ($s['label'] ?? null) && ! empty($s['points']));
        if ($items->isEmpty() || ($this->options['legend'] ?? true) === false) {
            return '';
        }

        $out = [];
        $x = self::LEFT + 8;
        $y = self::TOP + 14;
        foreach ($items as $s) {
            $color = $s['color'] ?? '#333';
            $dash = isset($s['dash']) ? " stroke-dasharray=\"{$s['dash']}\"" : '';
            $out[] = "<line x1=\"{$x}\" y1=\"".($y - 4).'" x2="'.($x + 16).'" y2="'.($y - 4)."\" stroke=\"{$color}\" stroke-width=\"2\"{$dash}/>";
            $out[] = '<text x="'.($x + 20).'" y="'.$y.'" font-size="10" fill="#222">'.e($s['label']).'</text>';
            $y += 13;
        }

        return '<g class="oto-xychart-legend">'.implode('', $out).'</g>';
    }

    /* ---- Presets for the extended tests ---- */

    public static function speech(array $data): self
    {
        $colors = ['right' => AudiogramChart::COLORS['right'], 'left' => AudiogramChart::COLORS['left'], 'binaural' => '#7b3fbf', 'ff_unaided' => '#555', 'ff_aided' => '#178a3c'];
        $labels = ['right' => 'Right', 'left' => 'Left', 'binaural' => 'Binaural', 'ff_unaided' => 'FF unaided', 'ff_aided' => 'FF aided'];
        $markers = ['right' => 'circle', 'left' => 'x', 'binaural' => 'square', 'ff_unaided' => 'dot', 'ff_aided' => 'square'];

        $series = collect($data['points'] ?? [])
            ->groupBy(fn ($p) => $p['condition'] ?? 'binaural')
            ->map(fn ($points, $condition) => [
                'label' => $labels[$condition] ?? $condition,
                'color' => $colors[$condition] ?? '#333',
                'marker' => $markers[$condition] ?? 'circle',
                'points' => $points->map(fn ($p) => [$p['level'] ?? null, $p['score'] ?? null])->all(),
            ])->values()->all();

        $ticks = [];
        foreach (range(0, 120, 10) as $v) {
            $ticks[$v] = (string) $v;
        }

        return new self(
            ['x' => ['min' => 0, 'max' => 120, 'ticks' => $ticks, 'label' => 'dB HL'], 'y' => ['min' => 0, 'max' => 100, 'step' => 10, 'label' => '% correct']],
            $series,
            ['title' => 'Speech graph'],
        );
    }

    public static function dpgram(array $data, string $ear): self
    {
        $bands = collect($data['bands'][$ear] ?? [])->sortKeys();
        $color = AudiogramChart::COLORS[$ear];

        return new self(
            self::frequencyAxes(500, 10000, ['y' => ['min' => -20, 'max' => 40, 'step' => 10, 'label' => 'dB SPL']]),
            [
                ['label' => 'Noise floor', 'color' => '#8d8d8d', 'dash' => '2 3', 'marker' => 'none', 'area_to' => -20, 'points' => $bands->map(fn ($r, $f) => [$f, $r['noise'] ?? null])->values()->all()],
                ['label' => 'DP '.($ear === 'right' ? 'Right' : 'Left'), 'color' => $color, 'marker' => $ear === 'right' ? 'circle' : 'x', 'points' => $bands->map(fn ($r, $f) => [$f, $r['dp'] ?? null])->values()->all()],
            ],
            ['title' => ucfirst($ear).' DP-gram'],
        );
    }

    public static function rem(array $data, string $ear): self
    {
        $styles = [
            'reug' => ['#8d8d8d', '2 3'], 'rear_50' => ['#178a3c', null], 'rear_65' => [AudiogramChart::COLORS[$ear], null],
            'rear_80' => ['#7b3fbf', null], 'target_65' => ['#f08a00', '6 3'], 'reig_65' => ['#0b7d86', null], 'mpo' => ['#111', '1 2'],
        ];
        $labels = ['reug' => 'REUG', 'rear_50' => 'REAR 50', 'rear_65' => 'REAR 65', 'rear_80' => 'REAR 80', 'target_65' => 'Target 65', 'reig_65' => 'REIG 65', 'mpo' => 'MPO'];

        $series = [];
        foreach ($data['curves'][$ear] ?? [] as $curve => $values) {
            [$color, $dash] = $styles[$curve] ?? ['#333', null];
            $series[] = array_filter([
                'label' => $labels[$curve] ?? $curve, 'color' => $color, 'dash' => $dash, 'marker' => 'dot',
                'points' => collect($values)->map(fn ($v, $f) => [(int) $f, $v])->values()->all(),
            ], fn ($v) => $v !== null);
        }

        return new self(self::frequencyAxes(250, 8000, ['y' => ['min' => -10, 'max' => 130, 'step' => 10, 'label' => 'dB']]), $series, ['title' => ucfirst($ear).' REM']);
    }

    private static function frequencyAxes(int $min, int $max, array $overrides): array
    {
        $ticks = collect([250 => '.25', 500 => '.5', 1000 => '1', 2000 => '2', 4000 => '4', 8000 => '8'])
            ->filter(fn ($label, $f) => $f >= $min && $f <= $max)->all();

        return ['x' => ['min' => $min * 0.85, 'max' => $max * 1.15, 'log' => true, 'ticks' => $ticks, 'label' => 'kHz'], ...$overrides];
    }
}
