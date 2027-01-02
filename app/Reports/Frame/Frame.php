<?php

namespace App\Reports\Frame;

use App\Models\Lab;
use App\Reports\ClinicalReport;
use App\Reports\Layout;
use Illuminate\Support\Str;

/**
 * The header and footer a clinic designs on its canvas (Lab settings, Header & footer).
 *
 *   ['w' => 215.9, 'header' => ['h' => 40, 'items' => [...]], 'footer' => ['h' => 49, 'items' => [...]]]
 *
 * Everything is in millimetres. Items are placed from the top left of their own band, and the
 * results are printed between the two bands. normalize() is applied to everything the canvas
 * sends, so a stored design holds only known items with sane values, never HTML.
 */
final class Frame
{
    public const SETTING = 'reports.frame';

    public const HEADER_RANGE = [5, 90];

    public const FOOTER_RANGE = [5, 110];

    /** Header and footer together; the rest of a Letter page is kept for the results. */
    public const MAX_TOTAL = 149;

    public const MAX_ITEMS = 60;

    public const BANDS = ['header', 'footer'];

    public const TYPES = ['text', 'image', 'rect', 'ellipse', 'line', 'icon', 'qr'];

    /** Pictures kept in Lab settings: replacing one there replaces it here too. */
    public const PICTURES = ['logo' => 'Logo', 'signature' => 'Signature', 'stamp' => 'Stamp'];

    /** Words in a text that are filled in when printing. */
    public const TOKENS = [
        'clinic' => 'Clinic name', 'address' => 'Address', 'city' => 'City', 'phone' => 'Phone', 'email' => 'Email',
        'signatory' => 'Signatory name', 'signatory_title' => 'Signatory title', 'page' => 'Page number', 'pages' => 'Number of pages',
    ];

    /** The design of a lab, or the standard one until it has saved its own. */
    public static function forLab(Lab $lab): array
    {
        $saved = $lab->setting(self::SETTING);

        return is_array($saved) && isset($saved['header'], $saved['footer']) ? $saved : Designs::standard($lab);
    }

    public static function isSaved(Lab $lab): bool
    {
        return is_array($lab->setting(self::SETTING));
    }

    /** @return array{0: float, 1: float} height of the header and of the footer in mm */
    public static function heights(Lab $lab): array
    {
        $frame = self::forLab($lab);

        return [(float) $frame['header']['h'], (float) $frame['footer']['h']];
    }

    public static function paperWidth(Lab $lab): float
    {
        return Layout::size('portrait', ClinicalReport::size($lab))[0];
    }

    /** The design on paper of another width: centred, and what reaches from edge to edge still does. */
    public static function forWidth(array $frame, float $width): array
    {
        $from = (float) $frame['w'];
        if (abs($from - $width) < 0.05) {
            return $frame;
        }
        foreach (self::BANDS as $band) {
            foreach ($frame[$band]['items'] as &$item) {
                $wide = ! ($item['rot'] ?? 0) && $item['x'] <= 0.5 && $item['x'] + $item['w'] >= $from - 0.5;
                [$item['x'], $item['w']] = $wide ? [0.0, $width] : [round($item['x'] + ($width - $from) / 2, 2), $item['w']];
            }
            unset($item);
        }
        $frame['w'] = $width;

        return $frame;
    }

    public static function normalize(array $frame, int $labId): array
    {
        $width = self::number($frame['w'] ?? null, 100, 420, 210);
        $header = self::number($frame['header']['h'] ?? null, ...self::HEADER_RANGE, default: 40);
        $footer = self::number($frame['footer']['h'] ?? null, self::FOOTER_RANGE[0], min(self::FOOTER_RANGE[1], self::MAX_TOTAL - $header), 49);
        $seen = [];

        $band = function (string $key, float $height) use ($frame, $width, $labId, &$seen) {
            $items = is_array($frame[$key]['items'] ?? null) ? $frame[$key]['items'] : [];

            return ['h' => $height, 'items' => collect($items)
                ->filter(fn ($i) => is_array($i) && in_array($i['type'] ?? null, self::TYPES, true))
                ->take(self::MAX_ITEMS)
                ->map(function (array $i) use ($width, $height, $labId, &$seen) {
                    $id = preg_match('/^[a-z0-9_-]{1,40}$/i', $s = self::string($i['id'] ?? '')) && ! isset($seen[$s]) ? $s : 'f'.Str::lower(Str::random(9));
                    $seen[$id] = true;

                    return ['id' => $id, 'type' => $i['type'], ...self::common($i, $width, $height), ...self::own($i, $labId)];
                })->values()->all()];
        };

        return ['w' => $width, 'header' => $band('header', $header), 'footer' => $band('footer', $footer)];
    }

    private static function common(array $i, float $width, float $height): array
    {
        $w = self::number($i['w'] ?? null, 1, $width, 20);
        $h = self::number($i['h'] ?? null, 0.5, 120, 10);

        return array_filter([
            'x' => self::number($i['x'] ?? null, -$w / 2, $width - $w / 2, 0),
            'y' => self::number($i['y'] ?? null, -$h / 2, max(0, $height - $h / 2), 0),
            'w' => $w,
            'h' => $h,
            'rot' => self::number($i['rot'] ?? null, -180, 180, 0) ?: null,
            'op' => ($op = self::number($i['op'] ?? null, 0.05, 1, 1)) < 1 ? $op : null,
            'name' => Str::limit(trim(self::string($i['name'] ?? '')), 40, '') ?: null,
            'hidden' => filter_var($i['hidden'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
            'locked' => filter_var($i['locked'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
            'g' => preg_match('/^[a-z0-9]{1,20}$/i', $g = self::string($i['g'] ?? '')) ? $g : null,
        ], fn ($v) => $v !== null);
    }

    private static function own(array $i, int $labId): array
    {
        $dash = fn () => in_array($i['dash'] ?? null, ['dashed', 'dotted'], true) ? $i['dash'] : 'solid';

        return match ($i['type']) {
            'text' => [
                'font' => Fonts::key($i['font'] ?? null),
                'size' => self::number($i['size'] ?? null, 4, 72, 10),
                'color' => self::color($i['color'] ?? null, '#1f2937'),
                'line' => self::number($i['line'] ?? null, 0.8, 3, 1.25),
                'paras' => RichText::normalize(is_array($i['paras'] ?? null) ? $i['paras'] : []),
            ],
            'image' => [
                'src' => self::picture($i['src'] ?? null, $labId),
                'crop' => self::crop($i['crop'] ?? null),
                'radius' => self::number($i['radius'] ?? null, 0, 100, 0),
                'flip' => filter_var($i['flip'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
            'rect', 'ellipse' => [
                'fill' => self::color($i['fill'] ?? null, null),
                'stroke' => self::color($i['stroke'] ?? null, null),
                'sw' => self::number($i['sw'] ?? null, 0.1, 5, 0.4),
                'dash' => $dash(),
                'radius' => self::number($i['radius'] ?? null, 0, 100, 0),
            ],
            'line' => [
                'color' => self::color($i['color'] ?? null, '#1f2937'),
                'sw' => self::number($i['sw'] ?? null, 0.1, 5, 0.4),
                'dash' => $dash(),
            ],
            'icon' => [
                'icon' => isset(Icons::ALL[self::string($i['icon'] ?? '')]) ? $i['icon'] : 'phone',
                'color' => self::color($i['color'] ?? null, '#1f2937'),
            ],
            'qr' => [
                'value' => Str::limit(trim(self::string($i['value'] ?? '')), 300, ''),
                'color' => self::color($i['color'] ?? null, '#000000'),
            ],
        };
    }

    /** logo, signature, stamp, or a picture this lab uploaded for its header and footer. */
    public static function picture(mixed $src, int $labId): ?string
    {
        $src = self::string($src);

        return isset(self::PICTURES[$src]) || preg_match('#^labs/'.$labId.'/branding/[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,5}$#', $src) ? $src : null;
    }

    /** What is cut off left, top, right and bottom, as parts of the whole picture. */
    private static function crop(mixed $crop): array
    {
        $c = array_map(fn ($k) => self::number(is_array($crop) ? ($crop[$k] ?? null) : null, 0, 0.95, 0, 4), [0, 1, 2, 3]);

        return $c[0] + $c[2] > 0.95 || $c[1] + $c[3] > 0.95 ? [0.0, 0.0, 0.0, 0.0] : $c;
    }

    public static function color(mixed $value, ?string $default): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : $default;
    }

    public static function number(mixed $value, float $min, float $max, float $default, int $decimals = 2): float
    {
        return is_numeric($value) && is_finite((float) $value) ? round(max($min, min($max, (float) $value)), $decimals) : $default;
    }

    public static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @return list<string> uploaded pictures used in a design */
    public static function files(?array $frame): array
    {
        return collect(self::BANDS)->flatMap(fn ($band) => $frame[$band]['items'] ?? [])
            ->where('type', 'image')->pluck('src')->filter(fn ($src) => $src && ! isset(self::PICTURES[$src]))->unique()->values()->all();
    }

    /** Whether the clinic's signature is part of the design. */
    public static function hasSignature(array $frame): bool
    {
        return collect(self::BANDS)->flatMap(fn ($band) => $frame[$band]['items'])->reject(fn ($i) => $i['hidden'] ?? false)
            ->contains(fn ($i) => ($i['type'] === 'image' && $i['src'] === 'signature') || ($i['type'] === 'text' && str_contains(RichText::plain($i['paras']), '{signatory}')));
    }
}
