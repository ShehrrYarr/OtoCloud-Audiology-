<?php

namespace App\Charts;

use App\DeviceTests\AbrReading;
use App\DeviceTests\AbrTrace;

/**
 * One ear's ABR curves, one row per level, loudest on top. Used by the ABR tab
 * (interactive: marks can be dragged, see abr-marks.js) and by the report.
 */
class AbrChart
{
    private const LEFT = 40;

    private const RIGHT = 10;

    private const TOP = 34;

    private const BOTTOM = 34;

    private const INK = '#1f2937';

    /** nV from top to bottom that a curve needs to fill its row. */
    private const SMALLEST_FULL_SIZE = 250;

    private const TALLEST_ROW = 190;

    /** Marks of a curve that leaves the drawing stay in it. */
    private const HIGHEST_MARK = 27;

    private float $row;

    private float $perNanovolt;

    private array $levels;

    /** @param  array{width?: int, height?: int, interactive?: bool, norms?: bool, ink?: Ink|null}  $options  'ink': drawn for paper */
    public function __construct(private AbrReading $reading, private array $options = [])
    {
        $this->options += ['width' => 460, 'height' => 480, 'interactive' => false, 'norms' => true, 'ink' => null];
        $shown = $reading->shown();
        $this->levels = array_values(array_unique(array_map(fn (AbrTrace $t) => $t->level, $shown)));
        $this->options['height'] = min($this->options['height'], self::TOP + self::BOTTOM + self::TALLEST_ROW * max(1, count($this->levels)));
        $height = $this->options['height'] - self::TOP - self::BOTTOM;
        $this->row = $height / max(1, count($this->levels));

        // Never enlarged beyond this by itself: without a response, noise must look like noise.
        // A curve's own height doesn't count here, otherwise all the others would change with it.
        $tallest = self::SMALLEST_FULL_SIZE;
        $top = 1;
        foreach ($shown as $trace) {
            $curve = $trace->curve($reading->window());
            $tallest = max($tallest, max($curve) - min($curve));
            $top = $trace->level === $this->levels[0] ? max($top, max($curve)) : $top;
        }
        // A tall curve may reach into its neighbours a little, like on paper from any ABR device.
        // The highest one leaves room for its marks.
        $this->perNanovolt = min(min($this->row * 1.25, $height * 0.5) / $tallest, (self::TOP + $this->row / 2 - 32) / $top) * $reading->zoom();
    }

    public function x(float $ms): float
    {
        return round(self::LEFT + $ms / $this->reading->windowMs() * ($this->options['width'] - self::LEFT - self::RIGHT), 2);
    }

    public function render(): string
    {
        ['width' => $w, 'height' => $h, 'interactive' => $interactive] = $this->options;
        $ear = $this->reading->test->ear;
        $color = AudiogramChart::COLORS[$ear];
        $bottom = $h - self::BOTTOM;
        $right = $w - self::RIGHT;
        $clip = 'abr'.$this->reading->test->id.($interactive ? 's' : 'p');
        $out = [];

        $scale = $interactive ? ' data-x0="'.self::LEFT.'" data-x1="'.$right.'" data-ms="'.$this->reading->windowMs().'" data-per-ms="'.$this->reading->samplesPerMs().'" data-y0="'.self::HIGHEST_MARK.'" data-y1="'.($bottom - 5).'"' : '';
        $out[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$w} {$h}\" preserveAspectRatio=\"xMidYMin meet\" class=\"oto-abr\" role=\"".($interactive ? 'group' : 'img').'" aria-label="'.ucfirst($ear)." ABR curves\"{$scale} font-family=\"Arial, Helvetica, sans-serif\">";
        $out[] = "<defs><clipPath id=\"{$clip}\"><rect x=\"".self::LEFT.'" y="0" width="'.($right - self::LEFT)."\" height=\"{$bottom}\"/></clipPath></defs>";

        for ($ms = 0; $ms <= $this->reading->windowMs(); $ms += 2) {
            $x = $this->x($ms);
            $out[] = "<line x1=\"{$x}\" y1=\"".(self::TOP - 14)."\" x2=\"{$x}\" y2=\"{$bottom}\" stroke=\"".($this->options['ink'] ? '#999' : '#d5d9de')."\" stroke-width=\"0.8\"/>";
            $out[] = "<text x=\"{$x}\" y=\"".($bottom + 14)."\" text-anchor=\"middle\" font-size=\"11\" fill=\"#333\">{$ms}</text>";
        }
        $out[] = '<line x1="'.self::LEFT."\" y1=\"{$bottom}\" x2=\"{$right}\" y2=\"{$bottom}\" stroke=\"#333\" stroke-width=\"1\"/>";
        $out[] = '<text x="'.$right.'" y="'.($h - 5).'" text-anchor="end" font-size="10" fill="#555">ms</text>';
        $out[] = '<text x="4" y="12" font-size="10" fill="#555">dB nHL</text>';

        if ($this->options['norms']) {
            $out[] = $this->normalAreas();
        }
        foreach ($this->levels as $i => $level) {
            $y = round($this->middle($i), 2);
            $out[] = '<text x="'.(self::LEFT - 6).'" y="'.($y + 4)."\" text-anchor=\"end\" font-size=\"12\" fill=\"#222\">{$level}</text>";
            // Always said: the scale bar isn't right for such a curve.
            $heights = array_values(array_unique(array_map(fn (AbrTrace $t) => (string) $t->stretch, array_filter($this->reading->shown(), fn (AbrTrace $t) => $t->level === $level))));
            foreach ($heights === ['1'] ? [] : $heights as $n => $height) {
                $out[] = '<text x="'.(self::LEFT - 6).'" y="'.($y + 16 + 11 * $n)."\" text-anchor=\"end\" font-size=\"11\" fill=\"#555\">×{$height}</text>";
            }
        }

        $marks = [];
        $drawn = [];
        foreach ($this->reading->shown() as $trace) {
            $y = $this->middle(array_search($trace->level, $this->levels, true));
            $points = [];
            foreach ($trace->curve($this->reading->window()) as $i => $nanovolt) {
                $points[] = $this->x($i / $this->reading->samplesPerMs()).','.round($y - $nanovolt * $this->perNanovolt * $trace->stretch, 2);
            }
            $path = implode(' ', $points);
            // Repeats lie on top of each other, so it is easy to see whether they agree.
            $repeat = in_array($trace->level, $drawn, true) ? ' stroke-opacity="0.5"' : '';
            $drawn[] = $trace->level;
            $out[] = "<polyline clip-path=\"url(#{$clip})\" points=\"{$path}\" fill=\"none\" stroke=\"{$color}\" stroke-width=\"1.4\" stroke-linejoin=\"round\"{$repeat}".($interactive ? " data-trace=\"{$trace->index}\"" : '').'/>';
            if ($interactive) {
                $out[] = "<polyline points=\"{$path}\" fill=\"none\" stroke=\"transparent\" stroke-width=\"16\" class=\"oto-abr-hit\" data-hit=\"{$trace->index}\"/>";
            }
            foreach ($trace->marks as $wave => $mark) {
                if ($mark['confirmed'] || $interactive) {
                    $sample = min(count($points) - 1, max(0, (int) round($mark['ms'] * $this->reading->samplesPerMs())));
                    [$markX, $markY] = array_map('floatval', explode(',', $points[$sample]));
                    $marks[] = $this->mark($trace, $wave, $mark, $markX, max(self::HIGHEST_MARK, min($bottom - 5, $markY)));
                }
            }
        }
        array_push($out, ...$marks); // above every curve
        $out[] = $this->scaleBar($right);
        $out[] = '</svg>';

        $drawing = implode("\n", array_filter($out));

        return $this->options['ink']?->finish($drawing) ?? $drawing;
    }

    private function middle(int $row): float
    {
        return self::TOP + $this->row * ($row + 0.5);
    }

    private function normalAreas(): string
    {
        $out = '';
        foreach ($this->levels as $i => $level) {
            foreach (['I', 'III', 'V'] as $wave) {
                if ($range = $this->reading->normal($wave, $level)) {
                    [$from, $to] = array_map($this->x(...), $range);
                    $height = min($this->row * 0.86, 70);
                    $out .= "<rect class=\"oto-abr-norm\" data-norm=\"{$wave}\" x=\"{$from}\" y=\"".round($this->middle($i) - $height / 2, 2).'" width="'.round($to - $from, 2).'" height="'.round($height, 2).'" '
                        // Grey areas would hide the curves on a black and white print.
                        .($this->options['ink'] ? 'fill="none" stroke="#666" stroke-width="0.9" stroke-dasharray="4 3"/>' : 'fill="#8a929c" fill-opacity="0.24"/>');
                }
            }
        }

        return $out;
    }

    private function mark(AbrTrace $trace, string $wave, array $mark, float $x, float $y): string
    {
        $label = $mark['confirmed'] ? $wave : "{$wave}?";
        $doubtful = $wave === 'V' && $trace->status === 'doubtful';
        $dash = $mark['confirmed'] && ! $doubtful ? '' : ' stroke-dasharray="2 2"';
        $ink = $mark['confirmed'] ? self::INK : '#6b7280';
        $above = round(max(-18, 12 - $y), 2); // stays on the paper when the curves are enlarged
        $body = "<line x1=\"0\" y1=\"-15\" x2=\"0\" y2=\"5\" stroke=\"{$ink}\" stroke-width=\"1.4\"{$dash}/>"
            ."<text y=\"{$above}\" text-anchor=\"middle\" font-size=\"12\" font-weight=\"700\" fill=\"{$ink}\" stroke=\"#fff\" stroke-width=\"3\" paint-order=\"stroke\">".($doubtful ? "({$label})" : $label).'</text>';

        if (! $this->options['interactive']) {
            return "<g transform=\"translate({$x} {$y})\">{$body}</g>";
        }
        $time = number_format($mark['ms'], 2);

        return "<g transform=\"translate({$x} {$y})\" class=\"oto-abr-mark\" tabindex=\"0\" role=\"slider\" aria-label=\"Wave {$wave} at {$trace->level} dB\" aria-valuemin=\"0\" aria-valuemax=\"{$this->reading->windowMs()}\" aria-valuenow=\"{$time}\" aria-valuetext=\"{$time} ms".($mark['confirmed'] ? '' : ', suggested by the Sentiero')
            ."\" data-mark=\"{$wave}\" data-on=\"{$trace->index}\" data-at=\"{$mark['ms']}\"><rect x=\"-13\" y=\"-32\" width=\"26\" height=\"42\" fill=\"transparent\"/>{$body}</g>";
    }

    private function scaleBar(float $right): string
    {
        $nanovolt = collect([10, 20, 50, 100, 200, 500, 1000, 2000, 5000])->last(fn ($n) => $n * $this->perNanovolt <= max(26, min(70, $this->row)));
        if (! $nanovolt) {
            return '';
        }
        $h = round($nanovolt * $this->perNanovolt, 2);
        $x = $right - 7;
        $y = 20;

        return "<path d=\"M".($x - 4)." {$y} H".($x + 4)." M{$x} {$y} V".($y + $h).' M'.($x - 4).' '.($y + $h).' H'.($x + 4)."\" stroke=\"#178a3c\" stroke-width=\"1.4\" fill=\"none\"/>"
            ."<text x=\"{$right}\" y=\"12\" text-anchor=\"end\" font-size=\"10\" fill=\"#178a3c\">".($nanovolt / 1000).' µV</text>';
    }
}
