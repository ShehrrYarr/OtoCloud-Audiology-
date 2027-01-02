<?php

namespace App\Reports\Frame;

use App\Charts\Ink;
use App\Reports\ReportContext;

/** The designed header and footer as HTML. The canvas draws its items the same way (frame-items.js). */
final class Renderer
{
    /** Text is laid out four times larger and scaled down, so that lines break at the same words on every screen and in the PDF. */
    public const TEXT_SCALE = 4;

    /** Both bands of one page of the given width. */
    public static function page(array $frame, ReportContext $ctx, float $width): string
    {
        $frame = Frame::forWidth($frame, $width);
        $values = self::values($ctx);

        return collect(Frame::BANDS)->map(fn (string $band) => '<div class="oto-frame is-'.$band.'" style="height:'.$frame[$band]['h'].'mm">'
            .collect($frame[$band]['items'])->reject(fn ($i) => $i['hidden'] ?? false)->map(fn ($i) => self::item($i, $ctx, $values))->implode('')
            .'</div>')->implode('');
    }

    /** @return array<string, string> */
    public static function values(ReportContext $ctx): array
    {
        $lab = $ctx->lab;

        return [
            'clinic' => (string) $lab->name, 'address' => (string) $lab->address, 'city' => (string) $lab->city,
            'phone' => (string) $lab->phone, 'email' => (string) $lab->email,
            'signatory' => (string) ($ctx->setting('reports.signatory_name') ?: $ctx->session?->examiner_name),
            'signatory_title' => (string) $ctx->setting('reports.signatory_title'),
            // Results that run over several pages are counted in the browser.
            'page' => '<span class="r-page">'.$ctx->pageNumber.'</span>', 'pages' => '<span class="r-pages">'.$ctx->pageCount.'</span>',
        ];
    }

    private static function item(array $i, ReportContext $ctx, array $values): string
    {
        $black = $ctx->ink() === Ink::Black;
        $ink = fn (string $color) => $black ? self::black($color) : $color;
        $inner = match ($i['type']) {
            'text' => self::text($i, $values, $ink),
            'image' => self::image($i, $ctx),
            'rect', 'ellipse' => self::shape($i, $black),
            'line' => '<div class="fr-line" style="border-top:'.$i['sw'].'mm '.$i['dash'].' '.($black ? self::blackLine($i['color']) : $i['color']).'"></div>',
            'icon' => '<svg viewBox="0 0 24 24" fill="'.$ink($i['color']).'" aria-hidden="true"><path d="'.Icons::ALL[$i['icon']][1].'"/></svg>',
            'qr' => self::qr($i, $ink),
        };
        if ($inner === '') {
            return '';
        }
        $style = "left:{$i['x']}mm;top:{$i['y']}mm;width:{$i['w']}mm;height:{$i['h']}mm;"
            .(isset($i['rot']) ? "transform:rotate({$i['rot']}deg);" : '').(isset($i['op']) ? "opacity:{$i['op']};" : '');

        return '<div class="fr-item fr-'.$i['type'].'" style="'.$style.'">'.$inner.'</div>';
    }

    private static function text(array $i, array $values, \Closure $ink): string
    {
        $html = RichText::html($i['paras'], $values, $ink);

        return $html === '' ? '' : '<div class="fr-words" style="font-family:'.Fonts::css($i['font']).';font-size:'.($i['size'] * self::TEXT_SCALE).'pt;line-height:'.$i['line'].';color:'.$ink($i['color']).'">'.$html.'</div>';
    }

    private static function image(array $i, ReportContext $ctx): string
    {
        $path = match ($i['src']) {
            'logo' => $ctx->lab->logo_path,
            'signature' => $ctx->lab->signature_path,
            'stamp' => $ctx->setting('reports.stamp_path'),
            default => $i['src'],
        };
        if (! $src = $ctx->asset($path)) {
            return '';
        }
        $flip = $i['flip'] ? 'transform:scaleX(-1);' : '';
        if (isset(Frame::PICTURES[$i['src']])) {
            $style = 'inset:0;width:100%;height:100%;object-fit:contain;'.$flip;
        } else {
            // The sides are those of the picture as it is seen, also when it is mirrored.
            [$l, $t, $r, $b] = $i['crop'];
            [$w, $h] = [1 - $l - $r, 1 - $t - $b];
            $style = 'width:'.round(100 / $w, 3).'%;height:'.round(100 / $h, 3).'%;left:'.round(-100 * $l / $w, 3).'%;top:'.round(-100 * $t / $h, 3).'%;'.$flip;
        }

        return '<div class="fr-picture" style="border-radius:'.$i['radius'].'mm"><img src="'.e($src).'" alt="" style="'.$style.'"></div>';
    }

    private static function shape(array $i, bool $black): string
    {
        $fill = $i['fill'] ? ($black ? self::grey($i['fill']) : $i['fill']) : 'transparent';
        $border = $i['stroke'] ? "border:{$i['sw']}mm {$i['dash']} ".($black ? self::blackLine($i['stroke']) : $i['stroke']).';' : '';
        $radius = $i['type'] === 'ellipse' ? '50%' : $i['radius'].'mm';

        return '<div class="fr-shape" style="background:'.$fill.';'.$border.'border-radius:'.$radius.'"></div>';
    }

    private static function qr(array $i, \Closure $ink): string
    {
        $qr = Qr::make(Qr::value($i['value']));

        return $qr ? '<svg viewBox="'.implode(' ', [-Qr::EDGE, -Qr::EDGE, $qr['size'] + 2 * Qr::EDGE, $qr['size'] + 2 * Qr::EDGE]).'" fill="'.$ink($i['color']).'" shape-rendering="crispEdges" role="img" aria-label="QR code"><path fill="#fff" d="M-9-9h999v999h-999z"/><path d="'.$qr['path'].'"/></svg>' : '';
    }

    private static function light(string $color): float
    {
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    }

    /** For a printer without colours: solid black, or white on a dark background. */
    private static function black(string $color): string
    {
        return self::light($color) > 0.75 ? '#ffffff' : '#000000';
    }

    /** Lines and borders: a pale one is meant to be seen on white paper, only a white one is for a dark background. */
    private static function blackLine(string $color): string
    {
        return self::light($color) > 0.96 ? '#ffffff' : '#000000';
    }

    private static function grey(string $color): string
    {
        $light = self::light($color);
        // White words must stay readable on it, and black ones on a pale background.
        $level = (int) round(255 * ($light > 0.75 ? max($light, 0.9) : min($light, 0.25)));

        return sprintf('#%1$02x%1$02x%1$02x', $level);
    }
}
