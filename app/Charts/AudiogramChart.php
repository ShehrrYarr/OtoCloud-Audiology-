<?php

namespace App\Charts;

use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\HearingScale;
use App\Models\AudiogramPoint;
use Illuminate\Support\Collection;

/**
 * Server-side SVG audiogram, matching the Diagnostic Suite / OtoAccess layout:
 * octave labels on top (.125 … 8 kHz), inter-octaves below (.75 1.5 3 6),
 * -10 … 120 dB HL downwards, Right/FF1 in red, Left/FF2 in blue, bone in green.
 *
 * Used by the AUD editor, the customer portal and printed reports, so all
 * three always look identical.
 */
class AudiogramChart
{
    public const COLORS = [
        'right' => '#e0262f',
        'left' => '#1f4fd8',
        'bone' => '#178a3c',
    ];

    public const OCTAVES = [125, 250, 500, 1000, 2000, 4000, 8000];

    public const INTER_OCTAVES = [750, 1500, 3000, 6000];

    public const HF = [9000, 10000, 11200, 12500, 14000, 16000, 18000, 20000];

    public const MIN_DB = -10;

    public const MAX_DB = 120;

    /** 460 before the left margin was halved; the frequency spacing is unchanged (≈ 56.9 units per octave). */
    private const W = 446;

    private const H = 430;

    private const LEFT = 48;

    private const TOP = 44;

    private const RIGHT = 14;

    private const BOTTOM = 42;

    /** Padding so .125 and 8 kHz symbols are not on the frame: a quarter octave before 125 Hz, half an octave after the last frequency. */
    private const PAD_LEFT_OCTAVES = 0.25;

    private const PAD_RIGHT_OCTAVES = 0.5;

    /**
     * @param  'right'|'left'  $side
     * @param  Collection<int, AudiogramPoint>  $points  all points of the session (filtered here)
     * @param  array{title?: string, hf?: bool, overlays?: list<string>, hide_unmasked?: bool, offset_bone?: bool, id?: string, tinted?: bool, scale?: HearingScale, ink?: Ink|null}  $options  'ink': drawn for paper
     */
    public function __construct(
        private string $side,
        private Collection $points,
        private array $options = [],
    ) {}

    public static function color(string $key): string
    {
        return self::COLORS[$key];
    }

    /** Geometry shared with the editor's JavaScript so clicks map to frequency/dB. */
    public static function geometry(bool $hf = false): array
    {
        return [
            'width' => self::W,
            'height' => self::H,
            'left' => self::LEFT,
            'top' => self::TOP,
            'plotWidth' => self::W - self::LEFT - self::RIGHT,
            'plotHeight' => self::H - self::TOP - self::BOTTOM,
            'padOctaves' => self::PAD_LEFT_OCTAVES, // octaves before 125 Hz (the editor maps clicks from the left edge)
            'spanOctaves' => self::spanOctaves($hf),
            'minDb' => self::MIN_DB,
            'maxDb' => self::MAX_DB,
            'frequencies' => self::frequencies($hf),
        ];
    }

    /** @return list<int> */
    public static function frequencies(bool $hf = false): array
    {
        $standard = [125, 250, 500, 750, 1000, 1500, 2000, 3000, 4000, 6000, 8000];

        return $hf ? [...$standard, ...self::HF] : $standard;
    }

    private static function spanOctaves(bool $hf): float
    {
        return log($hf ? 20000 / 125 : 8000 / 125, 2) + self::PAD_LEFT_OCTAVES + self::PAD_RIGHT_OCTAVES;
    }

    private function hf(): bool
    {
        return (bool) ($this->options['hf'] ?? false);
    }

    public function x(int|float $frequency): float
    {
        $g = self::geometry($this->hf());
        $octave = log($frequency / 125, 2) + self::PAD_LEFT_OCTAVES;

        return round(self::LEFT + $octave / $g['spanOctaves'] * $g['plotWidth'], 2);
    }

    public function y(int|float $db): float
    {
        $plotHeight = self::H - self::TOP - self::BOTTOM;

        return round(self::TOP + ($db - self::MIN_DB) / (self::MAX_DB - self::MIN_DB) * $plotHeight, 2);
    }

    public function render(): string
    {
        $hf = $this->hf();
        $id = $this->options['id'] ?? 'aud-'.$this->side;
        $title = e($this->options['title'] ?? ($this->side === 'right' ? 'Right/FF1' : 'Left/FF2'));
        $ear = $this->side === 'right' ? self::COLORS['right'] : self::COLORS['left'];
        $w = self::W;
        $h = self::H;

        $svg = [];
        // On paper all frequencies are written below the graph, so the strip above it is left out.
        $view = $this->ink() ? '0 30 '.$w.' '.($h - 30) : "0 0 {$w} {$h}";
        $svg[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"{$view}\" class=\"oto-audiogram\" role=\"img\" aria-labelledby=\"{$id}-title\" font-family=\"Arial, Helvetica, sans-serif\">";
        $svg[] = "<title id=\"{$id}-title\">{$title} audiogram</title>";
        // No gradient on paper: printers turn even a faint one into dots.
        $svg[] = $this->ink() ? '' : $this->defs($id, $ear);
        $svg[] = $this->frame($id);

        foreach ($this->options['overlays'] ?? [] as $overlay) {
            $svg[] = match ($overlay) {
                'severity' => $this->severityOverlay(),
                'banana' => $this->bananaOverlay(),
                'sounds' => $this->soundsOverlay(),
                'phonemes' => $this->phonemesOverlay(),
                default => '',
            };
        }

        $svg[] = $this->ink() ? $this->paperGrid($hf) : $this->grid($hf);
        $svg[] = $this->series();
        $svg[] = '</svg>';
        $drawing = implode("\n", array_filter($svg));

        return $this->ink()?->finish($drawing) ?? $drawing;
    }

    private function ink(): ?Ink
    {
        return $this->options['ink'] ?? null;
    }

    private function defs(string $id, string $ear): string
    {
        $tint = ($this->options['tinted'] ?? true) ? $ear : '#ffffff';
        $opacity = ($this->options['tinted'] ?? true) ? '0.10' : '0';

        return <<<SVG
        <defs>
          <linearGradient id="{$id}-bg" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#ffffff" stop-opacity="1"/>
            <stop offset="1" stop-color="{$tint}" stop-opacity="{$opacity}"/>
          </linearGradient>
        </defs>
        SVG;
    }

    private function plotRight(): float
    {
        return self::W - self::RIGHT;
    }

    private function frame(string $id): string
    {
        $x = self::LEFT;
        $y = self::TOP;
        $pw = self::W - self::LEFT - self::RIGHT;
        $ph = self::H - self::TOP - self::BOTTOM;

        return "<rect x=\"{$x}\" y=\"{$y}\" width=\"{$pw}\" height=\"{$ph}\" fill=\"".($this->ink() ? '#fff' : "url(#{$id}-bg)")."\" stroke=\"#3d3d3d\" stroke-width=\"1.2\"/>";
    }

    private function grid(bool $hf): string
    {
        $out = [];
        $top = self::TOP;
        $bottom = self::H - self::BOTTOM;
        $left = self::LEFT;
        $right = $this->plotRight();

        for ($db = self::MIN_DB; $db <= self::MAX_DB; $db += 10) {
            $y = $this->y($db);
            $stroke = $db === 0 ? '#6b6b6b' : '#c9c9c9';
            $out[] = "<line x1=\"{$left}\" y1=\"{$y}\" x2=\"{$right}\" y2=\"{$y}\" stroke=\"{$stroke}\" stroke-width=\"0.8\"/>";
            $out[] = '<text x="'.($left - 6)."\" y=\"".($y + 4).'" text-anchor="end" font-size="12" fill="#222">'.$db.'</text>';
        }

        foreach (self::OCTAVES as $f) {
            $x = $this->x($f);
            $out[] = "<line x1=\"{$x}\" y1=\"{$top}\" x2=\"{$x}\" y2=\"{$bottom}\" stroke=\"#c9c9c9\" stroke-width=\"0.8\"/>";
            $label = $f < 1000 ? ltrim(rtrim(rtrim(number_format($f / 1000, 3), '0'), '.'), '0') : (string) ($f / 1000);
            $out[] = "<text x=\"{$x}\" y=\"".($top - 8)."\" text-anchor=\"middle\" font-size=\"12\" fill=\"#222\">{$label}</text>";
        }

        foreach (self::INTER_OCTAVES as $f) {
            $x = $this->x($f);
            $out[] = "<line x1=\"{$x}\" y1=\"{$top}\" x2=\"{$x}\" y2=\"{$bottom}\" stroke=\"#dcdcdc\" stroke-width=\"0.8\" stroke-dasharray=\"3 3\"/>";
            $label = $f < 1000 ? '.'.($f / 10) : rtrim(rtrim(number_format($f / 1000, 1), '0'), '.');
            $out[] = "<text x=\"{$x}\" y=\"".($bottom + 16)."\" text-anchor=\"middle\" font-size=\"12\" fill=\"#222\">{$label}</text>";
        }

        if ($hf) {
            foreach (self::HF as $f) {
                $x = $this->x($f);
                $out[] = "<line x1=\"{$x}\" y1=\"{$top}\" x2=\"{$x}\" y2=\"{$bottom}\" stroke=\"#e2d3b0\" stroke-width=\"0.8\"/>";
                if (in_array($f, [10000, 12500, 16000, 20000], true)) {
                    $label = rtrim(rtrim(number_format($f / 1000, 1), '0'), '.');
                    $out[] = "<text x=\"{$x}\" y=\"".($bottom + 16)."\" text-anchor=\"middle\" font-size=\"10\" fill=\"#8a6d1f\">{$label}</text>";
                }
            }
            $x8 = $this->x(8000) + 4;
            $out[] = "<text x=\"".($x8 + 4).'" y="'.($top - 8).'" font-size="10" fill="#8a6d1f">HF →</text>';
        }

        $out[] = '<text x="'.($left + 8).'" y="'.($bottom - 8).'" font-size="13" fill="#222">dB HL</text>';
        $out[] = '<text x="'.($right - 8).'" y="'.($top + 18).'" text-anchor="end" font-size="13" fill="#222">kHz</text>';

        return '<g class="oto-grid">'.implode('', $out).'</g>';
    }

    /** The clinic's own report: an even dark grid, and the frequencies below it in two rows. */
    private function paperGrid(bool $hf): string
    {
        $out = [];
        $top = self::TOP;
        $bottom = self::H - self::BOTTOM;
        $left = self::LEFT;
        $right = $this->plotRight();
        $line = fn (float $x1, float $y1, float $x2, float $y2) => "<line x1=\"{$x1}\" y1=\"{$y1}\" x2=\"{$x2}\" y2=\"{$y2}\" stroke=\"#555\" stroke-width=\"0.7\"/>";
        $text = fn (float $x, float $y, string $label, string $anchor = 'middle', float $size = 13.5) => "<text x=\"{$x}\" y=\"{$y}\" text-anchor=\"{$anchor}\" font-size=\"{$size}\" fill=\"#000\">{$label}</text>";
        $name = fn (int $f) => preg_replace('/^0(?=\.)/', '', (string) ($f / 1000));

        for ($db = self::MIN_DB; $db <= self::MAX_DB; $db += 10) {
            $out[] = $line($left, $this->y($db), $right, $this->y($db));
            $out[] = $text($left - 6, $this->y($db) + 4.5, (string) $db, 'end');
        }
        foreach (self::frequencies($hf) as $f) {
            $x = $this->x($f);
            $out[] = $line($x, $top, $x, $bottom);
            if ($f <= 8000) {
                $out[] = $text($x, $bottom + (in_array($f, [1000, 2000, 4000, 8000], true) ? 31 : 16), $name($f));
            } elseif (in_array($f, [10000, 12500, 16000, 20000], true)) {
                $out[] = $text($x, $bottom + 16, $name($f), size: 10);
            }
        }
        $out[] = $text($left + 6, $this->y(0) - 7, 'dB HL', 'start');
        $out[] = $text($right - 5, $bottom - 7, 'kHz', 'end');

        return '<g class="oto-grid">'.implode('', $out).'</g>';
    }

    /** Points belonging to this chart, with masked thresholds hiding unmasked ones if asked. */
    private function chartPoints(): Collection
    {
        $ears = $this->side === 'right' ? [Ear::Right, Ear::FF1] : [Ear::Left, Ear::FF2];
        $points = $this->points->filter(fn (AudiogramPoint $p) => in_array($p->ear, $ears, true));

        if (! $this->hf()) {
            $points = $points->filter(fn (AudiogramPoint $p) => $p->frequency_hz <= 8000);
        }

        if ($this->options['hide_unmasked'] ?? false) {
            $points = $points->reject(fn (AudiogramPoint $p) => ! $p->masked && $points->contains(
                fn (AudiogramPoint $o) => $o->masked && $o->ear === $p->ear && $o->conduction === $p->conduction
                    && $o->curve_type === $p->curve_type && $o->frequency_hz === $p->frequency_hz
            ));
        }

        return $points;
    }

    private function series(): string
    {
        $points = $this->chartPoints();
        $out = [];

        // Lines: one per ear/conduction/curve, through the best (masked-first) threshold at each frequency.
        $groups = $points
            ->reject(fn (AudiogramPoint $p) => $p->curve_type === CurveType::Tinnitus)
            ->groupBy(fn (AudiogramPoint $p) => $p->ear->value.'|'.$p->conduction->value.'|'.$p->curve_type->value);

        foreach ($groups as $group) {
            $sample = $group->first();
            $byFrequency = $group->groupBy('frequency_hz')
                ->map(fn (Collection $at) => $at->firstWhere('masked', true) ?? $at->first())
                ->sortKeys();

            $segments = [];
            $current = [];
            foreach ($byFrequency as $point) {
                if ($point->no_response) {
                    $segments[] = $current;
                    $current = [];

                    continue;
                }
                $current[] = $this->x($point->frequency_hz).','.$this->y($point->db_hl);
            }
            $segments[] = $current;

            $color = $this->colorFor($sample);
            $dash = match (true) {
                $sample->conduction === Conduction::Bone => ' stroke-dasharray="2 3"',
                $sample->curve_type !== CurveType::HL => ' stroke-dasharray="6 4"',
                $sample->conduction === Conduction::FreeField => ' stroke-dasharray="1 0"',
                default => '',
            };

            foreach ($segments as $segment) {
                if (count($segment) > 1) {
                    $out[] = '<polyline points="'.implode(' ', $segment)."\" fill=\"none\" stroke=\"{$color}\" stroke-width=\"1.4\"{$dash}/>";
                }
            }
        }

        foreach ($points as $point) {
            $out[] = $this->symbol($point);
        }

        return '<g class="oto-series">'.implode('', $out).'</g>';
    }

    private function colorFor(AudiogramPoint $point): string
    {
        if ($point->conduction === Conduction::Bone) {
            return self::COLORS['bone'];
        }

        return in_array($point->ear, [Ear::Right, Ear::FF1], true) ? self::COLORS['right'] : self::COLORS['left'];
    }

    /** One symbol from the OtoAccess legend, plus a no-response arrow when needed. */
    public function symbol(AudiogramPoint $point): string
    {
        $x = $this->x($point->frequency_hz);
        $y = $this->y($point->db_hl);
        $color = $this->colorFor($point);
        $right = in_array($point->ear, [Ear::Right, Ear::FF1], true);

        if ($point->conduction === Conduction::Bone && ($this->options['offset_bone'] ?? false)) {
            $x += $right ? -9 : 9;
        }

        $glyph = self::glyph($point->ear, $point->conduction, $point->curve_type, $point->masked, $color);
        $arrow = '';

        if ($point->no_response) {
            $dx = $right ? -11 : 11;
            $arrow = "<path d=\"M 0 6 L {$dx} 18\" stroke=\"{$color}\" stroke-width=\"1.6\" fill=\"none\"/>"
                .'<path d="M '.$dx.' 18 l '.($right ? 6 : -6).' -2 M '.$dx.' 18 l '.($right ? 1 : -1).' -6" stroke="'.$color.'" stroke-width="1.6" fill="none"/>';
        }

        $label = e(sprintf('%s %s %s%s %d Hz %d dB%s', ucfirst($point->ear->value), str_replace('_', ' ', $point->conduction->value),
            $point->masked ? 'masked ' : '', $point->curve_type->value, $point->frequency_hz, $point->db_hl, $point->no_response ? ' no response' : ''));

        return "<g class=\"oto-symbol\" transform=\"translate({$x} {$y})\" data-ear=\"{$point->ear->value}\" data-frequency=\"{$point->frequency_hz}\"><title>{$label}</title>{$glyph}{$arrow}</g>";
    }

    /**
     * Glyph centred on 0,0 — also used by the symbol legend.
     */
    public static function glyph(Ear $ear, Conduction $conduction, CurveType $curve, bool $masked, ?string $color = null): string
    {
        $right = in_array($ear, [Ear::Right, Ear::FF1], true);
        $color ??= $conduction === Conduction::Bone ? self::COLORS['bone'] : ($right ? self::COLORS['right'] : self::COLORS['left']);
        $stroke = "stroke=\"{$color}\" stroke-width=\"1.7\" fill=\"none\"";

        if ($curve === CurveType::MCL) {
            return "<text x=\"0\" y=\"5\" text-anchor=\"middle\" font-size=\"15\" font-weight=\"700\" fill=\"{$color}\">M</text>"
                .($masked ? "<rect x=\"-8\" y=\"-8\" width=\"16\" height=\"16\" {$stroke}/>" : '');
        }

        if ($curve === CurveType::UCL) {
            // OtoAccess UCL: an open-bottomed "Π" (boxed when masked).
            return "<path d=\"M -6 7 V -6 H 6 V 7 M -3 -6 V 5 M 3 -6 V 5\" {$stroke}/>"
                .($masked ? "<rect x=\"-9\" y=\"-9\" width=\"18\" height=\"18\" {$stroke}/>" : '');
        }

        if ($curve === CurveType::Tinnitus) {
            return "<text x=\"0\" y=\"5\" text-anchor=\"middle\" font-size=\"15\" font-weight=\"700\" fill=\"{$color}\">T</text>";
        }

        if ($conduction === Conduction::Bone) {
            return match (true) {
                $right && ! $masked => "<path d=\"M 5 -7 L -5 0 L 5 7\" {$stroke}/>",
                $right && $masked => "<path d=\"M 4 -8 H -3 V 8 H 4\" {$stroke}/>",
                ! $right && ! $masked => "<path d=\"M -5 -7 L 5 0 L -5 7\" {$stroke}/>",
                default => "<path d=\"M -4 -8 H 3 V 8 H -4\" {$stroke}/>",
            };
        }

        $base = match (true) {
            $right && ! $masked => "<circle cx=\"0\" cy=\"0\" r=\"7\" {$stroke}/>",
            $right && $masked => "<path d=\"M 0 -8 L 8 6 H -8 Z\" {$stroke}/>",
            ! $right && ! $masked => "<path d=\"M -6 -6 L 6 6 M 6 -6 L -6 6\" {$stroke}/>",
            default => "<rect x=\"-6.5\" y=\"-6.5\" width=\"13\" height=\"13\" {$stroke}/>",
        };

        // Free field (FF1/FF2) carries a small "F" like the Diagnostic Suite legend.
        if ($conduction === Conduction::FreeField) {
            $base .= "<text x=\"9\" y=\"10\" font-size=\"8\" font-weight=\"700\" fill=\"{$color}\">F</text>";
        }

        return $base;
    }

    /** Band fill per grade, so a grade looks the same whichever scale draws it. */
    private const SEVERITY_FILLS = [
        'Normal' => '#e8f5e9', 'Slight' => '#f1f8e9', 'Mild' => '#fffde7', 'Moderate' => '#fff3e0',
        'Mod. severe' => '#fce4ec', 'Severe' => '#ffebee', 'Profound' => '#f3e5f5', 'Complete' => '#ede7f6',
    ];

    private function severityOverlay(): string
    {
        $scale = $this->options['scale'] ?? HearingScale::DEFAULT;
        $out = [];
        $left = self::LEFT;
        $width = self::W - self::LEFT - self::RIGHT;

        foreach ($scale->bands(self::MIN_DB, self::MAX_DB) as [$from, $to, $label]) {
            $y = $this->y($from);
            $h = $this->y($to) - $y;
            $fill = $this->ink() ? '#ffffff' : self::SEVERITY_FILLS[$label] ?? '#f5f5f5';
            $out[] = "<rect x=\"{$left}\" y=\"{$y}\" width=\"{$width}\" height=\"{$h}\" fill=\"{$fill}\" opacity=\"0.85\"/>";
            // Thin bands (ASHA "Slight" is 10 dB) still fit a 10px label.
            $out[] = '<text x="'.($this->plotRight() - 6).'" y="'.($y + $h / 2 + 4).'" text-anchor="end" font-size="10" fill="#777" font-style="italic">'.$label.'</text>';
        }
        // Scale name in the empty half-octave strip left of 125 Hz, clear of the "dB HL" label below.
        $out[] = '<text x="'.($left + 3).'" y="'.($this->y(self::MIN_DB) + 11).'" font-size="9" fill="#888">'.$scale->label().'</text>';

        return '<g class="oto-overlay-severity">'.implode('', $out).'</g>';
    }

    private function bananaOverlay(): string
    {
        $upper = [[250, 28], [500, 22], [1000, 20], [2000, 20], [3000, 22], [4000, 25], [6000, 30]];
        $lower = [[6000, 42], [4000, 50], [3000, 53], [2000, 56], [1000, 58], [500, 60], [250, 55]];
        $points = collect([...$upper, ...$lower])->map(fn ($p) => $this->x($p[0]).','.$this->y($p[1]))->implode(' ');

        return "<g class=\"oto-overlay-banana\"><polygon points=\"{$points}\" fill=\"#f6d365\" fill-opacity=\"".($this->ink() ? 0 : 0.45)."\" stroke=\"#e0a800\" stroke-opacity=\"0.6\"/>"
            .'<text x="'.$this->x(1000).'" y="'.$this->y(40).'" text-anchor="middle" font-size="10" fill="#8a6d1f">speech</text></g>';
    }

    private function phonemesOverlay(): string
    {
        $phonemes = [['z', 250, 22], ['v', 260, 32], ['j', 310, 26], ['m', 300, 38], ['d', 380, 30], ['b', 420, 40], ['n', 460, 34], ['ng', 470, 46],
            ['e', 520, 38], ['l', 600, 44], ['u', 560, 52], ['i', 700, 48], ['o', 720, 55], ['a', 900, 50], ['r', 800, 42], ['p', 1500, 30],
            ['h', 1700, 24], ['g', 2000, 40], ['ch', 2300, 34], ['sh', 2600, 42], ['k', 3000, 32], ['f', 4000, 22], ['s', 5000, 26], ['th', 6000, 18]];

        return '<g class="oto-overlay-phonemes" font-size="11" font-style="italic" fill="#6a4c93" text-anchor="middle">'
            .collect($phonemes)->map(fn ($p) => '<text x="'.$this->x($p[1]).'" y="'.($this->y($p[2]) + 4).'">'.$p[0].'</text>')->implode('')
            .'</g>';
    }

    private function soundsOverlay(): string
    {
        $sounds = [['Leaves', 2000, 8], ['Ticking watch', 3000, 18], ['Whisper', 1500, 28], ['Birds', 5000, 30], ['Dog bark', 700, 72],
            ['Piano', 400, 82], ['Lawn mower', 250, 94], ['Motorbike', 2000, 100], ['Chainsaw', 4000, 110], ['Airplane', 1000, 116]];

        return '<g class="oto-overlay-sounds" font-size="10" fill="#5d6d7e" text-anchor="middle">'
            .collect($sounds)->map(fn ($s) => '<text x="'.$this->x($s[1]).'" y="'.($this->y($s[2]) + 4).'">'.$s[0].'</text>')->implode('')
            .'</g>';
    }
}
