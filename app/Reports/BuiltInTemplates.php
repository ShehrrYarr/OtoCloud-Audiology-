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
                    self::b('aud-r', 'audiogram', 10, 70, 93, 92, ['ear' => 'right', 'show_pta' => true]),
                    self::b('aud-l', 'audiogram', 107, 70, 93, 92, ['ear' => 'left', 'show_pta' => true]),
                    self::b('legend', 'legend', 10, 166, 190, 22),
                    self::b('diag', 'diagnosis', 10, 192, 190, 26),
                    self::b('rec', 'recommendations', 10, 221, 190, 24),
                    ...self::footer(),
                ]),
            ],
            'tympanogram' => [
                'name' => 'Tympanogram',
                'description' => '226 Hz tympanograms with values and acoustic reflexes.',
                'layout' => self::page([
                    ...self::header('TYMPANOMETRY'),
                    self::b('tymp-r', 'tympanogram', 10, 70, 93, 98, ['ear' => 'right']),
                    self::b('tymp-l', 'tympanogram', 107, 70, 93, 98, ['ear' => 'left']),
                    self::b('reflex', 'reflexes', 10, 172, 190, 26),
                    self::b('diag', 'diagnosis', 10, 202, 190, 24),
                    self::b('rec', 'recommendations', 10, 229, 190, 20),
                    self::b('ranges', 'tymp_ranges', 10, 251, 125, 27),
                    ...self::footer(sessionY: 279),
                ]),
            ],
            'combined' => [
                'name' => 'Combine PTA & Tymp',
                'description' => 'Audiogram and tympanometry on one page.',
                'layout' => self::page([
                    ...self::header('AUDIOLOGICAL EVALUATION'),
                    self::b('aud-r', 'audiogram', 10, 69, 80, 76, ['ear' => 'right']),
                    self::b('aud-l', 'audiogram', 120, 69, 80, 76, ['ear' => 'left']),
                    self::b('pta', 'pta', 10, 146, 190, 7),
                    self::b('legend', 'legend', 10, 154, 190, 15, ['rows' => ['HL'], 'font_size' => 7]),
                    self::b('tymp-r', 'tympanogram', 10, 170, 80, 57, ['ear' => 'right', 'show_values' => false]),
                    self::b('tymp-l', 'tympanogram', 120, 170, 80, 57, ['ear' => 'left', 'show_values' => false]),
                    self::b('tymp-t', 'tymp_table', 10, 228, 190, 15),
                    self::b('ranges', 'tymp_ranges', 10, 244, 128, 17, ['layout' => 'compact', 'font_size' => 7]),
                    self::b('diag', 'diagnosis', 10, 262, 128, 23, ['font_size' => 8.5]),
                    self::b('sig', 'signature', 142, 254, 58, 30),
                    self::b('page', 'page_number', 150, 287, 50, 5),
                ]),
            ],
            'full' => [
                'name' => 'Full diagnostic report',
                'description' => 'Audiogram, tympanometry, speech and every extended test that was performed.',
                'layout' => ['orientation' => 'portrait', 'pages' => [
                    ['blocks' => [
                        ...self::header('AUDIOLOGICAL EVALUATION'),
                        self::b('aud-r', 'audiogram', 10, 70, 93, 92, ['ear' => 'right', 'show_pta' => true]),
                        self::b('aud-l', 'audiogram', 107, 70, 93, 92, ['ear' => 'left', 'show_pta' => true]),
                        self::b('legend', 'legend', 10, 166, 190, 22),
                        self::b('aud-t', 'audiogram_table', 10, 191, 190, 34),
                        self::b('diag', 'diagnosis', 10, 228, 190, 26),
                        self::b('rec', 'recommendations', 10, 256, 190, 26),
                        self::b('page', 'page_number', 150, 287, 50, 5),
                    ]],
                    ['blocks' => [
                        self::b('client2', 'client', 10, 10, 190, 14, ['font_size' => 8]),
                        self::b('tymp-r', 'tympanogram', 10, 28, 93, 94, ['ear' => 'right']),
                        self::b('tymp-l', 'tympanogram', 107, 28, 93, 94, ['ear' => 'left']),
                        self::b('reflex', 'reflexes', 10, 123, 190, 26),
                        self::b('ranges', 'tymp_ranges', 10, 150, 190, 27),
                        self::b('speech-t', 'speech_table', 10, 179, 190, 30),
                        self::b('speech-g', 'speech_graph', 10, 211, 120, 74),
                        self::b('wr', 'wr_comments', 134, 211, 66, 74),
                        self::b('page2', 'page_number', 150, 287, 50, 5),
                    ]],
                    ['blocks' => [
                        self::b('client3', 'client', 10, 10, 190, 14, ['font_size' => 8]),
                        self::b('sisi', 'sisi', 10, 28, 190, 30),
                        self::b('quicksin', 'quicksin', 10, 60, 93, 36),
                        self::b('mld', 'mld', 107, 60, 93, 36),
                        self::b('dpoae', 'dpoae', 10, 99, 190, 112),
                        self::b('abris', 'abris', 10, 214, 125, 32),
                        self::b('sig', 'signature', 140, 257, 60, 28),
                        self::b('page3', 'page_number', 150, 287, 50, 5),
                    ]],
                    ['blocks' => [
                        self::b('client4', 'client', 10, 10, 190, 14, ['font_size' => 8]),
                        self::b('teoae', 'teoae', 10, 28, 190, 46),
                        self::b('vo', 'video_otoscopy', 10, 77, 190, 70),
                        self::b('rem', 'rem', 10, 150, 190, 105),
                        self::b('page4', 'page_number', 150, 287, 50, 5),
                    ]],
                    ['blocks' => [
                        self::b('client5', 'client', 10, 10, 190, 14, ['font_size' => 8]),
                        self::b('hit', 'hit', 10, 28, 190, 75),
                        self::b('fork', 'tuning_fork', 10, 106, 190, 32),
                        self::b('page5', 'page_number', 150, 287, 50, 5),
                    ]],
                ]],
            ],
        ];
    }

    private static function header(string $title): array
    {
        return [
            self::b('clinic', 'clinic', 10, 10, 130, 22),
            self::b('logo', 'logo', 150, 8, 50, 25),
            self::b('rule', 'line', 10, 34, 190, 2),
            self::b('client', 'client', 10, 38, 190, 16),
            self::b('referral', 'referral', 10, 55, 190, 5),
            self::b('title', 'title', 10, 61, 130, 8, ['text' => $title]),
            self::b('date', 'date', 140, 62, 60, 6),
        ];
    }

    private static function footer(float $sessionY = 262): array
    {
        return [
            self::b('session', 'session', 10, $sessionY, 120, 7),
            self::b('sig', 'signature', 140, 250, 60, 32),
            self::b('page', 'page_number', 150, 287, 50, 5),
        ];
    }

    private static function page(array $blocks): array
    {
        return ['orientation' => 'portrait', 'pages' => [['blocks' => $blocks]]];
    }

    private static function b(string $id, string $type, float $x, float $y, float $w, float $h, array $options = []): array
    {
        return compact('id', 'type', 'x', 'y', 'w', 'h', 'options');
    }
}
