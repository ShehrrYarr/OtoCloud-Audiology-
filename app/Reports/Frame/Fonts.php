<?php

namespace App\Reports\Frame;

/**
 * Fonts for the header and footer. Each one looks the same on the screen, on paper and in the PDF:
 * the first three have a twin with the same letter widths on the server, the others come with OtoCloud.
 */
final class Fonts
{
    /** key => [label, css, files in public/fonts/frame] */
    public const ALL = [
        'cambria' => ['Cambria', "Cambria,Caladea,Georgia,serif", null],
        'arial' => ['Arial', "Arial,'Liberation Sans',Helvetica,sans-serif", null],
        'times' => ['Times New Roman', "'Times New Roman','Liberation Serif',Times,serif", null],
        'poppins' => ['Poppins', "'Oto Poppins',sans-serif", 'poppins'],
        'montserrat' => ['Montserrat', "'Oto Montserrat',sans-serif", 'montserrat'],
        'playfair' => ['Playfair Display', "'Oto Playfair',serif", 'playfair-display'],
    ];

    private const FAMILY = ['poppins' => 'Oto Poppins', 'montserrat' => 'Oto Montserrat', 'playfair' => 'Oto Playfair'];

    public static function key(mixed $key): string
    {
        return is_string($key) && isset(self::ALL[$key]) ? $key : 'cambria';
    }

    public static function css(string $key): string
    {
        return self::ALL[self::key($key)][1];
    }

    /** @return list<string> font keys a design uses */
    public static function used(array $frame): array
    {
        return collect(Frame::BANDS)->flatMap(fn ($band) => $frame[$band]['items'])->where('type', 'text')
            ->flatMap(fn ($i) => [$i['font'], ...collect($i['paras'])->flatMap(fn ($p) => array_column($p['runs'], 'f'))])
            ->unique()->values()->all();
    }

    /** @font-face rules; for a PDF with the files inside, because it has no web address to load them from. */
    public static function faces(array $keys, bool $embed = false): string
    {
        $css = '';
        foreach ($keys as $key) {
            if (! $name = self::ALL[$key][2] ?? null) {
                continue;
            }
            foreach ([[400, 'normal'], [400, 'italic'], [700, 'normal'], [700, 'italic']] as [$weight, $style]) {
                $file = "fonts/frame/{$name}-{$weight}-{$style}.woff2";
                $url = $embed ? 'data:font/woff2;base64,'.base64_encode((string) file_get_contents(public_path($file))) : asset($file);
                $css .= "@font-face{font-family:'".self::FAMILY[$key]."';font-weight:{$weight};font-style:{$style};font-display:block;src:url(\"{$url}\") format(\"woff2\");}\n";
            }
        }

        return $css;
    }
}
