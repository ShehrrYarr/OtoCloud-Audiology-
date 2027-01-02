<?php

namespace App\Reports;

/**
 * Templates every lab starts with (the Print Wizard's "Audiogram",
 * "Tympanogram" and "Combine PTA & Tymp", plus a multi-page full report).
 * Read-only: labs duplicate them in the designer to make their own. A
 * 'dynamic' template builds its pages per session and isn't in the designer.
 */
final class BuiltInTemplates
{
    /** Heights of the standard header and footer, for which the blocks are placed (see Layout::refit). */
    private const FRAME = [40, 49];

    public static function all(): array
    {
        return [
            ClinicalReport::KEY => [
                'name' => 'Clinical report',
                'description' => 'Written results on page 1, then one page for each test done in the session.',
                'layout' => ClinicalReport::sample(),
                'dynamic' => true,
            ],
            'audiogram' => [
                'name' => 'Audiogram',
                'description' => 'Pure tone audiogram, both ears, with legend and findings.',
                'layout' => self::page([
                    ...self::header('PURE TONE AUDIOGRAM'),
                    self::b('aud-r', 'audiogram', 10, 66, 93, 90, ['ear' => 'right', 'show_pta' => true]),
                    self::b('aud-l', 'audiogram', 107, 66, 93, 90, ['ear' => 'left', 'show_pta' => true]),
                    self::b('legend', 'legend', 10, 158, 190, 20),
                    self::b('diag', 'diagnosis', 10, 181, 190, 28),
                    self::b('rec', 'recommendations', 10, 211, 190, 27),
                    self::b('session', 'session', 10, 240, 120, 7),
                ]),
            ],
            'tympanogram' => [
                'name' => 'Tympanogram',
                'description' => '226 Hz tympanograms with values and acoustic reflexes.',
                'layout' => self::page([
                    ...self::header('TYMPANOMETRY'),
                    self::b('tymp-r', 'tympanogram', 10, 66, 93, 78, ['ear' => 'right']),
                    self::b('tymp-l', 'tympanogram', 107, 66, 93, 78, ['ear' => 'left']),
                    self::b('reflex', 'reflexes', 10, 146, 190, 26),
                    self::b('diag', 'diagnosis', 10, 174, 190, 19),
                    self::b('rec', 'recommendations', 10, 194, 190, 18),
                    self::b('ranges', 'tymp_ranges', 10, 213, 125, 27),
                    self::b('session', 'session', 10, 241, 120, 7),
                ]),
            ],
            'combined' => [
                'name' => 'Combine PTA & Tymp',
                'description' => 'Audiogram and tympanometry on one page.',
                'layout' => self::page([
                    ...self::header('AUDIOLOGICAL EVALUATION', low: true),
                    self::b('aud-r', 'audiogram', 10, 62, 80, 62, ['ear' => 'right']),
                    self::b('aud-l', 'audiogram', 120, 62, 80, 62, ['ear' => 'left']),
                    self::b('pta', 'pta', 10, 124.5, 190, 7),
                    self::b('legend', 'legend', 10, 132, 190, 14, ['rows' => ['HL'], 'font_size' => 7]),
                    self::b('tymp-r', 'tympanogram', 10, 147, 80, 47, ['ear' => 'right', 'show_values' => false]),
                    self::b('tymp-l', 'tympanogram', 120, 147, 80, 47, ['ear' => 'left', 'show_values' => false]),
                    self::b('tymp-t', 'tymp_table', 10, 195, 190, 15),
                    self::b('ranges', 'tymp_ranges', 10, 211, 128, 17, ['layout' => 'compact', 'font_size' => 7]),
                    self::b('diag', 'diagnosis', 10, 229, 190, 19, ['font_size' => 8.5]),
                ]),
            ],
            'full' => [
                'name' => 'Full diagnostic report',
                'description' => 'Audiogram, tympanometry, speech and every extended test that was performed.',
                'layout' => ['orientation' => 'portrait', 'frame' => self::FRAME, 'pages' => [
                    ['blocks' => [
                        ...self::header('AUDIOLOGICAL EVALUATION', low: true),
                        self::b('aud-r', 'audiogram', 10, 62, 93, 78, ['ear' => 'right', 'show_pta' => true]),
                        self::b('aud-l', 'audiogram', 107, 62, 93, 78, ['ear' => 'left', 'show_pta' => true]),
                        self::b('legend', 'legend', 10, 141, 190, 20),
                        self::b('aud-t', 'audiogram_table', 10, 162, 190, 34),
                        self::b('diag', 'diagnosis', 10, 198, 190, 25),
                        self::b('rec', 'recommendations', 10, 224, 190, 24),
                    ]],
                    ['blocks' => [
                        self::b('client2', 'client', 10, 40, 190, 13, ['font_size' => 8]),
                        self::b('tymp-r', 'tympanogram', 10, 55, 93, 71, ['ear' => 'right']),
                        self::b('tymp-l', 'tympanogram', 107, 55, 93, 71, ['ear' => 'left']),
                        self::b('reflex', 'reflexes', 10, 128, 190, 26),
                        self::b('ranges', 'tymp_ranges', 10, 155, 190, 27),
                        self::b('speech-t', 'speech_table', 10, 184, 190, 31),
                        self::b('sisi', 'sisi', 10, 217, 190, 31),
                    ]],
                    ['blocks' => [
                        self::b('client3', 'client', 10, 40, 190, 13, ['font_size' => 8]),
                        self::b('speech-g', 'speech_graph', 10, 55, 120, 74),
                        self::b('wr', 'wr_comments', 134, 55, 66, 74),
                        self::b('quicksin', 'quicksin', 10, 131, 93, 34),
                        self::b('mld', 'mld', 107, 131, 93, 34),
                        self::b('dpoae', 'dpoae', 10, 167, 190, 81),
                    ]],
                    ['blocks' => [
                        self::b('client4', 'client', 10, 40, 190, 13, ['font_size' => 8]),
                        self::b('teoae', 'teoae', 10, 55, 190, 46),
                        self::b('abris', 'abris', 10, 103, 125, 32),
                        self::b('rem', 'rem', 10, 137, 190, 105),
                    ]],
                    ['blocks' => [
                        self::b('client5', 'client', 10, 40, 190, 13, ['font_size' => 8]),
                        self::b('vo', 'video_otoscopy', 10, 55, 190, 70),
                        self::b('hit', 'hit', 10, 127, 190, 75),
                        self::b('fork', 'tuning_fork', 10, 204, 190, 32),
                    ]],
                ]],
            ],
        ];
    }

    /** Client, title and date below the lab's header. */
    private static function header(string $title, bool $low = false): array
    {
        [$box, $y] = $low ? [12, 53.5] : [15, 57];

        return [
            self::b('client', 'client', 10, 40, 190, $box),
            self::b('title', 'title', 10, $y, 130, 8, ['text' => $title]),
            self::b('date', 'date', 140, $y + 1, 60, 6),
        ];
    }

    private static function page(array $blocks): array
    {
        return ['orientation' => 'portrait', 'frame' => self::FRAME, 'pages' => [['blocks' => $blocks]]];
    }

    private static function b(string $id, string $type, float $x, float $y, float $w, float $h, array $options = []): array
    {
        return compact('id', 'type', 'x', 'y', 'w', 'h', 'options');
    }
}
