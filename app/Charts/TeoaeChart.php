<?php

namespace App\Charts;

use App\Models\DeviceTest;

/** One TEOAE as measured by the Sentiero: response over noise by frequency, and the two waveforms. */
class TeoaeChart
{
    private const LEFT = 14;

    private const RIGHT = 10;

    private const FROM_HZ = 700;

    private const TO_HZ = 4500;

    /** The part of the waveform that is judged, in ms. */
    private const WINDOW = [5, 13];

    private array $data;

    private string $color;

    /** @param  array{width?: int, height?: int, ink?: Ink|null}  $options  'ink': drawn for paper */
    public function __construct(private DeviceTest $test, private array $options = [])
    {
        $this->options += ['width' => 460, 'height' => 400, 'ink' => null];
        $this->data = $test->payload_json['teoae'];
        $this->color = AudiogramChart::COLORS[$test->ear];
    }

    public function render(): string
    {
        ['width' => $w, 'height' => $h] = $this->options;
        $split = round($h * 0.5);

        $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$w} {$h}\" class=\"oto-teoae\" role=\"img\" aria-label=\"".ucfirst($this->test->ear).' TEOAE: response and noise by frequency, and the two waveforms" font-family="Arial, Helvetica, sans-serif">'
            .$this->graph(24, $split - 30).$this->waveforms($split + 16, $h - 20).'</svg>';

        return $this->options['ink']?->finish($svg) ?? $svg;
    }

    private function graph(float $top, float $bottom): string
    {
        $right = $this->options['width'] - self::RIGHT;
        $x = fn (float $hz) => round(self::LEFT + log($hz / self::FROM_HZ) / log(self::TO_HZ / self::FROM_HZ) * ($right - self::LEFT), 2);

        $signal = $this->between($this->data['signal_bins']);
        $noise = $this->between($this->data['noise_bins']);
        $highest = max(10, max($signal), max($noise)) * 1.05;
        $area = function (array $values, string $fill, string $name) use ($x, $top, $bottom, $highest) {
            $points = [];
            foreach ($values as $hz => $value) {
                $points[] = $x($hz).','.round($bottom - max(0, $value) / $highest * ($bottom - $top), 2);
            }

            return '<polygon data-area="'.$name.'" points="'.$x(array_key_first($values)).','.$bottom.' '.implode(' ', $points).' '.$x(array_key_last($values)).','.$bottom."\" fill=\"{$fill}\"/>";
        };

        // Black and white: the response is an outline and the noise is striped, so they stay apart without grey.
        $response = $this->color;
        $grey = '#c9ced6';
        $out = '';
        if ($this->options['ink'] === Ink::Black) {
            $stripes = 'teoae-noise-'.$this->test->id;
            $response = '#ffffff" stroke="#000000" stroke-width="1.4';
            $grey = "url(#{$stripes})\" stroke=\"#000000\" stroke-width=\"0.8";
            $out = "<defs><pattern id=\"{$stripes}\" width=\"5\" height=\"5\" patternUnits=\"userSpaceOnUse\" patternTransform=\"rotate(45)\"><rect width=\"5\" height=\"5\" fill=\"#ffffff\"/><path d=\"M0 0V5\" stroke=\"#000000\" stroke-width=\"1.1\"/></pattern></defs>";
        }
        $out .= $area($signal, $response, 'response').$area($noise, $grey, 'noise');
        $out .= '<path d="M'.self::LEFT." {$top} V{$bottom} H{$right}\" stroke=\"#333\" stroke-width=\"1\" fill=\"none\"/>";
        foreach ([700 => '0.7', 1000 => '1', 1500 => '1.5', 2000 => '2', 3000 => '3', 4000 => '4'] as $hz => $label) {
            $out .= '<text x="'.$x($hz).'" y="'.($bottom + 14).'" text-anchor="middle" font-size="11" fill="#333">'.$label.'</text>';
        }
        $out .= '<text x="'.$right.'" y="'.($bottom + 14).'" text-anchor="end" font-size="10" fill="#555">kHz</text>';

        return $out."<rect x=\"".self::LEFT."\" y=\"6\" width=\"12\" height=\"8\" fill=\"{$response}\"/><text x=\"".(self::LEFT + 16).'" y="14" font-size="10" fill="#333">Response</text>'
            .'<rect x="'.(self::LEFT + 72).'" y="6" width="12" height="8" fill="'.$grey.'"/><text x="'.(self::LEFT + 88).'" y="14" font-size="10" fill="#333">Noise</text>';
    }

    /** Bins by frequency inside the drawn range, with the edges filled in. */
    private function between(array $bins): array
    {
        $step = $this->data['bin_hz'];
        $at = function (float $hz) use ($bins, $step) {
            $i = min(count($bins) - 1, $hz / $step);
            $low = $bins[(int) floor($i)] ?? 0;

            return $low + (($bins[(int) ceil($i)] ?? $low) - $low) * ($i - floor($i));
        };

        $values = [self::FROM_HZ => $at(self::FROM_HZ)];
        foreach (array_keys($bins) as $i) {
            if ($i * $step > self::FROM_HZ && $i * $step < self::TO_HZ) {
                $values[$i * $step] = $bins[$i];
            }
        }

        return $values + [self::TO_HZ => $at(self::TO_HZ)];
    }

    private function waveforms(float $top, float $bottom): string
    {
        $right = $this->options['width'] - self::RIGHT;
        $waves = $this->data['waves'];
        $perMs = $this->data['sample_rate'] / 1000;
        $length = max(2, ...array_map(fn ($w) => count($w['samples']), $waves));
        $x = fn (float $ms) => round(self::LEFT + $ms * $perMs / $length * ($right - self::LEFT), 2);
        $middle = ($top + $bottom - 14) / 2;
        $half = ($bottom - 14 - $top) / 2;
        $highest = max(1e-6, ...array_map(fn ($w) => max(array_map('abs', $w['samples'] ?: [0])) * abs($w['scale']), $waves));

        $out = '<rect x="'.$x(self::WINDOW[0]).'" y="'.($middle - $half * 0.55).'" width="'.($x(min(self::WINDOW[1], $length / $perMs)) - $x(self::WINDOW[0])).'" height="'.($half * 1.1).'" '
            .($this->options['ink'] ? 'fill="none" stroke="#666" stroke-width="0.9" stroke-dasharray="4 3"/>' : 'fill="#eceff3"/>');
        $out .= '<line x1="'.self::LEFT."\" y1=\"{$middle}\" x2=\"{$right}\" y2=\"{$middle}\" stroke=\"#9aa1ab\" stroke-width=\"0.8\"/>";
        foreach ([[$this->color, 1.5], ['#1f2937', 0.9]] as $i => [$color, $width]) {
            $points = [];
            foreach ($waves[$i]['samples'] as $n => $value) {
                $points[] = $x($n / $perMs).','.round($middle - $value * $waves[$i]['scale'] / $highest * $half, 2);
            }
            $out .= '<polyline points="'.implode(' ', $points)."\" fill=\"none\" stroke=\"{$color}\" stroke-width=\"{$width}\" stroke-linejoin=\"round\"".($i === 1 && $this->options['ink'] === Ink::Black ? ' stroke-dasharray="3 2"' : '').'/>';
        }
        foreach ([[0, 'start'], [self::WINDOW[0], 'middle'], [self::WINDOW[1], 'end']] as [$ms, $anchor]) {
            $out .= '<text x="'.min($right, $x($ms)).'" y="'.($bottom + 4)."\" text-anchor=\"{$anchor}\" font-size=\"11\" fill=\"#333\">{$ms} ms</text>";
        }

        return $out;
    }
}
