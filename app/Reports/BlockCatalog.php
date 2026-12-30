<?php

namespace App\Reports;

use App\Diagnostics\Catalog;

/**
 * Blocks that can be placed on a report page (the designer's palette, like
 * the OtoAccess report designer's General / AUD / IMP / … block lists).
 *
 * Option types: text, textarea, number, select, checks, bool, color, image.
 * Sizes are millimetres on an A4 page.
 */
final class BlockCatalog
{
    public const GROUPS = [
        'general' => 'General',
        'aud' => 'AUD',
        'imp' => 'IMP',
        'oto' => 'Otoscopic',
        'tf' => 'Tuning fork',
        'speech' => 'Speech',
        'oae' => 'OAE',
        'abr' => 'ABR',
        'rem' => 'REM',
        'hit' => 'HIT',
        'vo' => 'Video otoscopy',
    ];

    private const ALIGN = ['type' => 'select', 'label' => 'Align', 'options' => ['left' => 'Left', 'center' => 'Center', 'right' => 'Right']];

    private const EAR = ['type' => 'select', 'label' => 'Ear', 'options' => ['right' => 'Right', 'left' => 'Left']];

    /** Hearing-loss scale for PTA grades and severity bands; 'lab' follows Lab settings. */
    private const SCALE = ['type' => 'select', 'label' => 'Hearing-loss scale', 'options' => ['lab' => 'Lab default', 'bsa' => 'BSA', 'who' => 'WHO', 'asha' => 'ASHA'], 'default' => 'lab'];

    private const PROBE = ['type' => 'select', 'label' => 'Probe tone', 'options' => ['226' => '226 Hz', '678' => '678 Hz', '1000' => '1000 Hz'], 'default' => '226'];

    /** @return array<string, array{label: string, group: string, icon: string, w: float, h: float, options: array<string, array>}> */
    public static function all(): array
    {
        static $blocks;

        return $blocks ??= self::build();
    }

    public static function exists(string $type): bool
    {
        return isset(self::all()[$type]);
    }

    public static function get(string $type): array
    {
        return self::all()[$type] ?? throw new \InvalidArgumentException("Unknown block [{$type}].");
    }

    /** Block options merged over their defaults. */
    public static function options(string $type, array $options = []): array
    {
        $defaults = collect(self::get($type)['options'])->map(fn ($o) => $o['default'] ?? null)->all();

        return [...$defaults, ...array_intersect_key($options, $defaults)];
    }

    /** Palette for the designer, grouped. */
    public static function palette(): array
    {
        return collect(self::all())
            ->map(fn ($b, $type) => ['type' => $type, 'label' => $b['label'], 'icon' => $b['icon'], 'group' => $b['group'], 'w' => $b['w'], 'h' => $b['h'], 'options' => $b['options']])
            ->groupBy('group')
            ->map(fn ($items, $group) => ['key' => $group, 'label' => self::GROUPS[$group], 'blocks' => $items->values()->all()])
            ->values()
            ->all();
    }

    private static function build(): array
    {
        $common = [
            'border' => ['type' => 'bool', 'label' => 'Border', 'default' => false],
        ];
        $text = fn (float $size = 9) => ['font_size' => ['type' => 'number', 'label' => 'Font size (pt)', 'min' => 5, 'max' => 40, 'step' => 0.5, 'default' => $size]];
        $moduleOptions = [
            'show_title' => ['type' => 'bool', 'label' => 'Show title', 'default' => true],
            'hide_if_empty' => ['type' => 'bool', 'label' => 'Hide when not tested', 'default' => true],
            ...$text(8),
        ];

        $blocks = [
            // ---- General ----
            'logo' => ['label' => 'Logo', 'group' => 'general', 'icon' => 'ri-image-circle-line', 'w' => 45, 'h' => 22, 'options' => [
                'align' => [...self::ALIGN, 'default' => 'right'],
            ]],
            'clinic' => ['label' => 'Clinic information', 'group' => 'general', 'icon' => 'ri-hospital-line', 'w' => 120, 'h' => 22, 'options' => [
                'show' => ['type' => 'checks', 'label' => 'Show', 'options' => ['name' => 'Name', 'address' => 'Address', 'phone' => 'Phone', 'email' => 'Email'], 'default' => ['name', 'address', 'phone', 'email']],
                'align' => [...self::ALIGN, 'default' => 'left'],
                ...$text(9),
            ]],
            'client' => ['label' => 'Client information', 'group' => 'general', 'icon' => 'ri-user-3-line', 'w' => 190, 'h' => 16, 'options' => [
                'fields' => ['type' => 'checks', 'label' => 'Fields', 'options' => [
                    'person_id' => 'Person ID', 'first_name' => 'First name', 'last_name' => 'Last name', 'gender' => 'Gender',
                    'birth_date' => 'Birth date', 'age' => 'Age', 'mobile' => 'Mobile', 'cnic' => 'CNIC',
                ], 'default' => ['person_id', 'first_name', 'last_name', 'gender']],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => ['card' => 'Rounded card', 'plain' => 'Plain'], 'default' => 'card'],
                ...$text(9),
            ]],
            'referral' => ['label' => 'Referred by', 'group' => 'general', 'icon' => 'ri-stethoscope-line', 'w' => 190, 'h' => 5, 'options' => [
                'label' => ['type' => 'text', 'label' => 'Label', 'default' => 'Referred by'],
                'show' => ['type' => 'checks', 'label' => 'Show', 'options' => ['specialty' => 'Specialty', 'hospital' => 'Hospital / clinic', 'city' => 'City'], 'default' => ['specialty', 'hospital']],
                'hide_if_empty' => ['type' => 'bool', 'label' => 'Hide when not referred', 'default' => true],
                ...$text(8.5),
            ]],
            'title' => ['label' => 'Title', 'group' => 'general', 'icon' => 'ri-heading', 'w' => 120, 'h' => 9, 'options' => [
                'text' => ['type' => 'text', 'label' => 'Text', 'default' => 'PURE TONE AUDIOGRAM'],
                'align' => [...self::ALIGN, 'default' => 'left'],
                'color' => ['type' => 'color', 'label' => 'Colour', 'default' => '#1f2937'],
                ...$text(15),
            ]],
            'text' => ['label' => 'Text', 'group' => 'general', 'icon' => 'ri-text', 'w' => 90, 'h' => 20, 'options' => [
                'text' => ['type' => 'textarea', 'label' => 'Text', 'default' => 'Text'],
                'align' => [...self::ALIGN, 'default' => 'left'],
                'bold' => ['type' => 'bool', 'label' => 'Bold', 'default' => false],
                ...$text(9),
            ]],
            'date' => ['label' => 'Date', 'group' => 'general', 'icon' => 'ri-calendar-line', 'w' => 60, 'h' => 7, 'options' => [
                'source' => ['type' => 'select', 'label' => 'Date of', 'options' => ['session' => 'Session', 'print' => 'Printing'], 'default' => 'session'],
                'label' => ['type' => 'text', 'label' => 'Label', 'default' => 'Date'],
                'format' => ['type' => 'select', 'label' => 'Format', 'options' => ['short' => '17/12/2026', 'long' => 'Thursday, December 17, 2026'], 'default' => 'short'],
                'align' => [...self::ALIGN, 'default' => 'right'],
                ...$text(9),
            ]],
            'session' => ['label' => 'Session information', 'group' => 'general', 'icon' => 'ri-file-info-line', 'w' => 120, 'h' => 7, 'options' => [
                'fields' => ['type' => 'checks', 'label' => 'Fields', 'options' => ['date' => 'Date & time', 'examiner' => 'Examiner', 'protocol' => 'Protocol'], 'default' => ['date', 'examiner', 'protocol']],
                ...$text(8),
            ]],
            'patient_line' => ['label' => 'Patient line', 'group' => 'general', 'icon' => 'ri-profile-line', 'w' => 180, 'h' => 21, 'options' => [
                ...$text(11),
            ]],
            'written_results' => ['label' => 'Written results', 'group' => 'general', 'icon' => 'ri-file-text-line', 'w' => 180, 'h' => 150, 'options' => [
                ...$text(11),
            ]],
            'diagnosis' => ['label' => 'Diagnosis', 'group' => 'general', 'icon' => 'ri-stethoscope-line', 'w' => 190, 'h' => 24, 'options' => [
                'title' => ['type' => 'text', 'label' => 'Heading', 'default' => 'Diagnosis / impression'],
                ...$text(9),
            ]],
            'recommendations' => ['label' => 'Recommendations', 'group' => 'general', 'icon' => 'ri-list-check-2', 'w' => 190, 'h' => 22, 'options' => [
                'title' => ['type' => 'text', 'label' => 'Heading', 'default' => 'Recommendations'],
                ...$text(9),
            ]],
            'comments' => ['label' => 'Comments', 'group' => 'general', 'icon' => 'ri-chat-3-line', 'w' => 190, 'h' => 16, 'options' => [
                'title' => ['type' => 'text', 'label' => 'Heading', 'default' => 'Comments'],
                ...$text(9),
            ]],
            'signature' => ['label' => 'Signature / stamp', 'group' => 'general', 'icon' => 'ri-quill-pen-line', 'w' => 60, 'h' => 30, 'options' => [
                'show_signature' => ['type' => 'bool', 'label' => 'Signature image', 'default' => true],
                'show_stamp' => ['type' => 'bool', 'label' => 'Stamp image', 'default' => true],
                'show_name' => ['type' => 'bool', 'label' => 'Signatory name', 'default' => true],
                'label' => ['type' => 'text', 'label' => 'Caption', 'default' => 'Audiologist'],
                ...$text(8),
            ]],
            'line' => ['label' => 'Line', 'group' => 'general', 'icon' => 'ri-separator', 'w' => 190, 'h' => 2, 'options' => [
                'thickness' => ['type' => 'number', 'label' => 'Thickness (mm)', 'min' => 0.1, 'max' => 3, 'step' => 0.1, 'default' => 0.4],
                'color' => ['type' => 'color', 'label' => 'Colour', 'default' => '#9ca3af'],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => ['solid' => 'Solid', 'dashed' => 'Dashed', 'dotted' => 'Dotted'], 'default' => 'solid'],
            ]],
            'image' => ['label' => 'Image', 'group' => 'general', 'icon' => 'ri-image-line', 'w' => 40, 'h' => 30, 'options' => [
                'path' => ['type' => 'image', 'label' => 'Picture', 'default' => null],
                'fit' => ['type' => 'select', 'label' => 'Fit', 'options' => ['contain' => 'Fit inside', 'cover' => 'Fill'], 'default' => 'contain'],
            ]],
            'page_number' => ['label' => 'Page number', 'group' => 'general', 'icon' => 'ri-hashtag', 'w' => 40, 'h' => 5, 'options' => [
                'align' => [...self::ALIGN, 'default' => 'right'],
                ...$text(7),
            ]],

            // ---- AUD ----
            'audiogram' => ['label' => 'Audiogram', 'group' => 'aud', 'icon' => 'ri-line-chart-line', 'w' => 93, 'h' => 92, 'options' => [
                'ear' => [...self::EAR, 'default' => 'right'],
                'show_title' => ['type' => 'bool', 'label' => 'Show title', 'default' => true],
                'overlays' => ['type' => 'checks', 'label' => 'Counseling overlays', 'options' => ['banana' => 'Speech banana', 'severity' => 'Severity areas', 'sounds' => 'Sound examples', 'phonemes' => 'Phonemes'], 'default' => []],
                'hf' => ['type' => 'select', 'label' => 'Graph type', 'options' => ['auto' => 'As in session', 'standard' => '125 Hz – 8 kHz', 'hf' => 'Extended to 20 kHz'], 'default' => 'auto'],
                'hide_unmasked' => ['type' => 'bool', 'label' => 'Hide unmasked where masked exist', 'default' => false],
                'offset_bone' => ['type' => 'bool', 'label' => 'Offset bone symbols', 'default' => false],
                'tinted' => ['type' => 'bool', 'label' => 'Tinted background', 'default' => true],
                'show_pta' => ['type' => 'bool', 'label' => 'PTA & grade under chart', 'default' => false],
                'scale' => self::SCALE,
            ]],
            'legend' => ['label' => 'Symbol legend', 'group' => 'aud', 'icon' => 'ri-shapes-line', 'w' => 190, 'h' => 22, 'options' => [
                'rows' => ['type' => 'checks', 'label' => 'Rows', 'options' => ['HL' => 'HL', 'MCL' => 'MCL', 'UCL' => 'UCL'], 'default' => ['HL', 'UCL']],
                ...$text(8),
            ]],
            'audiogram_table' => ['label' => 'Audiogram table', 'group' => 'aud', 'icon' => 'ri-table-line', 'w' => 190, 'h' => 34, 'options' => [
                'curve' => ['type' => 'select', 'label' => 'Curve', 'options' => ['HL' => 'HL', 'MCL' => 'MCL', 'UCL' => 'UCL', 'tinnitus' => 'Tinnitus'], 'default' => 'HL'],
                ...$text(7.5),
            ]],
            'pta' => ['label' => 'PTA & degree', 'group' => 'aud', 'icon' => 'ri-percent-line', 'w' => 190, 'h' => 8, 'options' => [
                'scale' => self::SCALE,
                ...$text(9),
            ]],
            'aud_examiner' => ['label' => 'AUD examiner', 'group' => 'aud', 'icon' => 'ri-user-star-line', 'w' => 90, 'h' => 7, 'options' => [
                'label' => ['type' => 'text', 'label' => 'Label', 'default' => 'Examiner'],
                ...$text(9),
            ]],

            // ---- IMP ----
            'tympanogram' => ['label' => 'Tympanogram', 'group' => 'imp', 'icon' => 'ri-pulse-line', 'w' => 93, 'h' => 92, 'options' => [
                'ear' => [...self::EAR, 'default' => 'right'],
                'probe' => self::PROBE,
                'show_title' => ['type' => 'bool', 'label' => 'Show title', 'default' => true],
                'normative_box' => ['type' => 'bool', 'label' => 'Normal range box', 'default' => true],
                'show_values' => ['type' => 'bool', 'label' => 'Values under chart', 'default' => true],
                'tinted' => ['type' => 'bool', 'label' => 'Tinted background', 'default' => true],
            ]],
            'tymp_table' => ['label' => 'Tymp values', 'group' => 'imp', 'icon' => 'ri-table-2', 'w' => 190, 'h' => 18, 'options' => [
                'probe' => self::PROBE,
                ...$text(8),
            ]],
            'tymp_ranges' => ['label' => 'Normal ranges', 'group' => 'imp', 'icon' => 'ri-list-check-2', 'w' => 125, 'h' => 27, 'options' => [
                'layout' => ['type' => 'select', 'label' => 'Layout', 'options' => ['standard' => 'Standard', 'compact' => 'Compact'], 'default' => 'standard'],
                ...$text(7.5),
            ]],
            'reflexes' => ['label' => 'Reflex table', 'group' => 'imp', 'icon' => 'ri-flashlight-line', 'w' => 190, 'h' => 24, 'options' => [...$text(8)]],

            // ---- Sentiero: curves as measured, with the reviewed marks ----
            'teoae_curves' => ['label' => 'TEOAE curves', 'group' => 'oae', 'icon' => 'ri-sound-module-line', 'w' => 190, 'h' => 120, 'options' => [...$text(9)]],
            'abr_curves' => ['label' => 'ABR curves', 'group' => 'abr', 'icon' => 'ri-brain-line', 'w' => 190, 'h' => 130, 'options' => [...$text(9)]],
            'abr_tables' => ['label' => 'ABR tables', 'group' => 'abr', 'icon' => 'ri-table-line', 'w' => 190, 'h' => 130, 'options' => [...$text(7.5)]],
        ];

        // Extended tests: one block per module, rendered from the module catalog.
        foreach (Catalog::all() as $key => $module) {
            $options = $moduleOptions;
            if (in_array($module['chart'] ?? null, ['dpgram', 'rem'], true) || $key === 'video_otoscopy') {
                $options = ['ear' => ['type' => 'select', 'label' => 'Ear', 'options' => ['both' => 'Both', 'right' => 'Right', 'left' => 'Left'], 'default' => 'both'], ...$options];
            }
            if (isset($module['chart'])) {
                $options = ['view' => ['type' => 'select', 'label' => 'Show', 'options' => ['chart' => 'Chart', 'table' => 'Table', 'both' => 'Chart and table'], 'default' => $key === 'speech_graph' ? 'chart' : 'both'], ...$options];
            }

            $blocks[$key] = [
                'label' => $module['label'],
                'group' => $module['group'],
                'icon' => Catalog::GROUPS[$module['group']]['icon'],
                'w' => 190,
                'h' => match ($key) { 'speech_graph' => 70, 'dpoae', 'rem' => 80, 'hit' => 60, 'video_otoscopy' => 62, 'wr_comments', 'mld' => 22, 'otoscopy' => 14, default => 32 },
                'options' => $options,
                'module' => true,
            ];
        }

        return collect($blocks)->map(fn ($b) => [...$b, 'options' => [...$b['options'], ...$common]])->all();
    }
}
