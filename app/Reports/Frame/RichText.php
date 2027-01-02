<?php

namespace App\Reports\Frame;

use Closure;
use Illuminate\Support\Str;

/**
 * Text in which every word can have its own look, kept as data instead of HTML:
 *
 *   [['align' => 'center', 'runs' => [['t' => 'Tel: ', 'b' => true], ['t' => '{phone}', 'c' => '#c0392b', 's' => 9]]], ...]
 *
 * A run carries only what differs from the text box: b, i, u, s (size in pt), c (colour), f (font).
 */
final class RichText
{
    public const MAX_PARAS = 30;

    public const MAX_RUNS = 60;

    private const TOKEN = '/\{([a-z_]+)\}/';

    public static function normalize(array $paras): array
    {
        $clean = collect($paras)->filter(fn ($p) => is_array($p))->take(self::MAX_PARAS)->map(fn (array $p) => [
            'align' => in_array($p['align'] ?? null, ['center', 'right'], true) ? $p['align'] : 'left',
            'runs' => collect(is_array($p['runs'] ?? null) ? $p['runs'] : [])->filter(fn ($r) => is_array($r))->take(self::MAX_RUNS)
                ->map(fn (array $r) => array_filter([
                    't' => Str::limit(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', Frame::string($r['t'] ?? '')) ?? '', 500, ''),
                    'b' => filter_var($r['b'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
                    'i' => filter_var($r['i'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
                    'u' => filter_var($r['u'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
                    's' => isset($r['s']) && is_numeric($r['s']) ? Frame::number($r['s'], 4, 72, 10) : null,
                    'c' => Frame::color($r['c'] ?? null, null),
                    'f' => isset($r['f']) && isset(Fonts::ALL[Frame::string($r['f'])]) ? $r['f'] : null,
                ], fn ($v) => $v !== null))
                ->filter(fn (array $r) => $r['t'] !== '')->values()->all(),
        ])->values()->all();

        return $clean ?: [['align' => 'left', 'runs' => []]];
    }

    public static function plain(array $paras): string
    {
        return collect($paras)->map(fn ($p) => collect($p['runs'])->pluck('t')->implode(''))->implode("\n");
    }

    /**
     * @param  array<string, string>  $values  what the words in {brackets} stand for; page numbers as HTML
     * @param  Closure(string): string  $ink  colour as printed
     */
    public static function html(array $paras, array $values, Closure $ink): string
    {
        $html = '';
        foreach ($paras as $para) {
            preg_match_all(self::TOKEN, collect($para['runs'])->pluck('t')->implode(''), $m);
            $known = array_intersect($m[1], array_keys(Frame::TOKENS));
            // "Tel: {phone}" disappears as a whole when the clinic has no phone number.
            if ($known && ! array_filter($known, fn ($token) => ($values[$token] ?? '') !== '')) {
                continue;
            }
            $runs = collect($para['runs'])->map(fn (array $run) => self::run($run, $values, $ink))->implode('');
            $html .= '<p style="text-align:'.$para['align'].'">'.($runs === '' ? '<br>' : $runs).'</p>';
        }

        return $html;
    }

    private static function run(array $run, array $values, Closure $ink): string
    {
        // A dot or dash before something that is empty goes with it.
        $text = preg_replace_callback('/(\s*[·•|,\-–]\s*)?\{([a-z_]+)\}/u', fn ($m) => isset(Frame::TOKENS[$m[2]]) && ($values[$m[2]] ?? '') === '' ? '' : $m[0], $run['t']) ?? $run['t'];
        $text = preg_replace_callback(self::TOKEN, fn ($m) => isset(Frame::TOKENS[$m[1]])
            ? (in_array($m[1], ['page', 'pages'], true) ? $values[$m[1]] : e($values[$m[1]] ?? '')) : $m[0], e($text));

        $style = implode('', array_filter([
            isset($run['b']) ? 'font-weight:700;' : null,
            isset($run['i']) ? 'font-style:italic;' : null,
            isset($run['u']) ? 'text-decoration:underline;' : null,
            isset($run['s']) ? 'font-size:'.($run['s'] * Renderer::TEXT_SCALE).'pt;' : null,
            isset($run['c']) ? 'color:'.$ink($run['c']).';' : null,
            isset($run['f']) ? 'font-family:'.Fonts::css($run['f']).';' : null,
        ]));

        return $style === '' ? $text : '<span style="'.$style.'">'.$text.'</span>';
    }
}
