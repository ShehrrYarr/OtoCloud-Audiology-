<?php

namespace App\Reports;

use App\Reports\Frame\Frame;
use Illuminate\Support\Str;

/**
 * Report layout: pages of absolutely positioned blocks in millimetres.
 *
 *   ['orientation' => 'portrait', 'pages' => [['blocks' => [['id', 'type', 'x', 'y', 'w', 'h', 'options' => []], …]], …]]
 *
 * 'frame' => [40, 49] means: with the lab's header and footer, whose heights the blocks were
 * placed for. refit() moves the blocks when the lab has made them higher or lower since.
 *
 * normalize() is applied to everything the designer sends, so a stored layout
 * only ever contains known blocks, sane geometry and whitelisted option values.
 */
final class Layout
{
    public const MAX_PAGES = 6;

    public const MAX_BLOCKS = 80;

    public const MIN_SIZE = 2;

    /** Page width and height in mm. Templates are A4; the clinical report can be on Letter paper. */
    public static function size(string $orientation, string $paper = 'a4'): array
    {
        [$short, $long] = $paper === 'letter' ? [215.9, 279.4] : [210, 297];

        return $orientation === 'landscape' ? [$long, $short] : [$short, $long];
    }

    public static function blank(): array
    {
        return ['orientation' => 'portrait', 'pages' => [['blocks' => []]]];
    }

    public static function normalize(array $layout, ?int $labId = null): array
    {
        $orientation = ($layout['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
        [$pw, $ph] = self::size($orientation);

        $pages = collect($layout['pages'] ?? [])
            ->take(self::MAX_PAGES)
            ->map(function ($page) use ($pw, $ph, $labId) {
                $seen = [];

                return ['blocks' => collect(is_array($page) ? ($page['blocks'] ?? []) : [])
                    ->filter(fn ($b) => is_array($b) && BlockCatalog::exists((string) ($b['type'] ?? '')))
                    ->take(self::MAX_BLOCKS)
                    ->map(function (array $b) use ($pw, $ph, $labId, &$seen) {
                        $id = preg_match('/^[a-z0-9_-]{1,40}$/i', (string) ($b['id'] ?? '')) ? $b['id'] : 'b'.Str::lower(Str::random(8));
                        while (isset($seen[$id])) {
                            $id = 'b'.Str::lower(Str::random(8));
                        }
                        $seen[$id] = true;

                        $w = self::clamp($b['w'] ?? 20, self::MIN_SIZE, $pw);
                        $h = self::clamp($b['h'] ?? 10, self::MIN_SIZE, $ph);

                        return [
                            'id' => $id,
                            'type' => $b['type'],
                            'x' => self::clamp($b['x'] ?? 0, 0, $pw - $w),
                            'y' => self::clamp($b['y'] ?? 0, 0, $ph - $h),
                            'w' => $w,
                            'h' => $h,
                            'options' => self::options($b['type'], is_array($b['options'] ?? null) ? $b['options'] : [], $labId),
                        ];
                    })->values()->all()];
            })
            ->values()
            ->all();

        $frame = is_array($layout['frame'] ?? null) && count($layout['frame']) === 2 ? array_values($layout['frame']) : null;

        return ['orientation' => $orientation, ...($frame ? ['frame' => [self::clamp($frame[0], ...Frame::HEADER_RANGE), self::clamp($frame[1], ...Frame::FOOTER_RANGE)]] : []),
            'pages' => $pages ?: [['blocks' => []]]];
    }

    /**
     * The layout for a header and footer of other heights. Blocks move with the header, and a page
     * that no longer fits between the two becomes lower, with smaller text.
     */
    public static function refit(array $layout, array $heights): array
    {
        if (! isset($layout['frame']) || array_map('floatval', $layout['frame']) == array_map('floatval', $heights)) {
            return $layout;
        }
        [$from, $top] = [(float) $layout['frame'][0], (float) $heights[0]];
        $room = self::size($layout['orientation'])[1] - $top - $heights[1];

        foreach ($layout['pages'] as &$page) {
            $needed = collect($page['blocks'])->max(fn ($b) => $b['y'] + $b['h'] - $from);
            $scale = $needed > $room ? max(0.3, $room / $needed) : 1;
            foreach ($page['blocks'] as &$block) {
                $block['y'] = round(max(0, $top + ($block['y'] - $from) * $scale), 1);
                $block['h'] = round(max(self::MIN_SIZE, $block['h'] * $scale), 1);
                if ($scale < 1 && isset(BlockCatalog::get($block['type'])['options']['font_size'])) {
                    $size = BlockCatalog::options($block['type'], $block['options'] ?? [])['font_size'];
                    $block['options']['font_size'] = round(max(5, $size * $scale), 1);
                }
            }
            unset($block);
        }
        unset($page);
        $layout['frame'] = [$top, (float) $heights[1]];

        return $layout;
    }

    /** Keep only known options with values of the right kind. */
    public static function options(string $type, array $options, ?int $labId = null): array
    {
        $clean = [];

        foreach (BlockCatalog::get($type)['options'] as $key => $schema) {
            if (! array_key_exists($key, $options)) {
                continue;
            }
            $value = $options[$key];

            $clean[$key] = match ($schema['type']) {
                'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'number' => is_numeric($value) ? self::clamp($value, $schema['min'], $schema['max']) : ($schema['default'] ?? null),
                'select' => array_key_exists((string) $value, $schema['options']) ? (string) $value : $schema['default'],
                'checks' => array_values(array_intersect(array_map('strval', (array) $value), array_map('strval', array_keys($schema['options'])))),
                'color' => is_string($value) && preg_match('/^#[0-9a-f]{3,8}$/i', $value) ? $value : $schema['default'],
                'image' => is_string($value) && $labId && preg_match('#^labs/'.$labId.'/report-assets/[A-Za-z0-9._-]+$#', $value) ? $value : null,
                'textarea' => Str::limit(is_scalar($value) ? (string) $value : '', 2000, ''),
                default => Str::limit(is_scalar($value) ? (string) $value : '', 200, ''),
            };
        }

        return $clean;
    }

    public static function blockCount(array $layout): int
    {
        return collect($layout['pages'] ?? [])->sum(fn ($p) => count($p['blocks'] ?? []));
    }

    private static function clamp(mixed $value, float $min, float $max): float
    {
        return round(max($min, min($max, (float) $value)), 1);
    }
}
