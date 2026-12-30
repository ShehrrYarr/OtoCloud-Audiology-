<?php

namespace App\Diagnostics;

/**
 * Structured definitions of the extended Diagnostic Suite tests. One
 * definition drives the entry form, its validation, the derived values
 * and the report block, so the three can never drift apart.
 *
 * Section types:
 *  - fields: scalar inputs            → data[field]            ('ears': one column per ear, by each field's 'ear')
 *  - grid:   fixed rows × columns     → data[grid][row][column]   (ears: data[grid][ear][row][column])
 *  - list:   rows the clinician adds  → data[list][i][column]
 *  - images: uploaded pictures by ear → data[images][ear][]
 *
 * A field may have a 'default'. Keys listed in a module's 'settings' only describe how
 * the test was done: without any result they aren't stored. 'quick' is a button that
 * fills in several fields at once.
 *
 * Input types: number, text, textarea, select, checks (multi-select), computed (read-only, see Calculations).
 */
final class Catalog
{
    public const EARS = ['right' => 'Right', 'left' => 'Left'];

    /** Suite tabs, in order, after AUD and IMP. */
    public const GROUPS = [
        'oto' => ['label' => 'Otoscopic', 'icon' => 'ri-search-eye-line', 'modules' => ['otoscopy']],
        'tf' => ['label' => 'Tuning fork', 'icon' => 'ri-music-2-line', 'modules' => ['tuning_fork']],
        'speech' => ['label' => 'Speech', 'icon' => 'ri-chat-voice-line', 'modules' => ['speech_table', 'speech_graph', 'wr_comments', 'mld', 'sisi', 'quicksin']],
        'oae' => ['label' => 'OAE', 'icon' => 'ri-sound-module-line', 'modules' => ['dpoae', 'teoae']],
        'abr' => ['label' => 'ABR', 'icon' => 'ri-brain-line', 'modules' => ['abris']],
        'rem' => ['label' => 'REM', 'icon' => 'ri-hearing-line', 'modules' => ['rem']],
        'hit' => ['label' => 'HIT', 'icon' => 'ri-cpu-line', 'modules' => ['hit']],
        'vo' => ['label' => 'Video', 'icon' => 'ri-camera-lens-line', 'modules' => ['video_otoscopy']],
    ];

    private const TRANSDUCERS = ['phones' => 'Headphones', 'inserts' => 'Insert phones', 'free_field' => 'Free field', 'bone' => 'Bone conductor'];

    private const RESULT = ['pass' => 'Pass', 'refer' => 'Refer', 'incomplete' => 'Incomplete', 'not_tested' => 'Not tested'];

    private const SPEECH_CONDITIONS = [
        'right' => 'Right', 'left' => 'Left', 'binaural' => 'Binaural',
        'ff_unaided' => 'Free field unaided', 'ff_aided' => 'Free field aided',
    ];

    /** Findings per ear, in the order they are printed. */
    public const OTOSCOPY = [
        'clear_canal' => 'Clear Canal', 'wax_partial' => 'Wax (partial)', 'wax_occluding' => 'Wax (blocking)',
        'otitis_externa' => 'Canal infection', 'foreign_body' => 'Foreign body',
        'intact_tm' => 'Intact T.M', 'dull_tm' => 'Dull T.M', 'retraction' => 'Retracted T.M', 'effusion' => 'Fluid behind T.M',
        'perforation' => 'T.M perforation', 'grommet' => 'Grommet', 'scarring' => 'Scarring', 'not_visible' => 'T.M not visible',
    ];

    /** Does the client blink at a loud sound? */
    public const APR = ['present' => 'Present', 'absent' => 'Absent', 'not_tested' => 'Not tested'];

    private const REM_CURVES = [
        'reug' => 'REUG (open ear gain)', 'rear_50' => 'REAR 50 dB', 'rear_65' => 'REAR 65 dB', 'rear_80' => 'REAR 80 dB',
        'target_65' => 'Target 65 dB', 'reig_65' => 'REIG 65 dB', 'mpo' => 'MPO / RESR 90',
    ];

    private const REM_FREQUENCIES = [250, 500, 750, 1000, 1500, 2000, 3000, 4000, 6000, 8000];

    /** @return array<string, array> */
    public static function all(): array
    {
        static $modules;

        return $modules ??= [
            'otoscopy' => [
                'label' => 'Otoscopic Examinations',
                'group' => 'oto',
                'intro' => 'Tick what you see in each ear, or type it in your own words. Leave an ear empty if it was not examined.',
                'quick' => ['label' => 'Both ears normal', 'values' => [
                    'right_findings' => ['clear_canal', 'intact_tm'], 'left_findings' => ['clear_canal', 'intact_tm'],
                ]],
                'sections' => [
                    ['type' => 'fields', 'ears' => true, 'fields' => [
                        ['key' => 'right_findings', 'ear' => 'right', 'label' => 'Right ear', 'type' => 'checks', 'options' => self::OTOSCOPY],
                        ['key' => 'right_notes', 'ear' => 'right', 'label' => 'Right ear, other', 'type' => 'textarea'],
                        ['key' => 'right_apr', 'ear' => 'right', 'label' => 'Auropalpebral reflex, right', 'type' => 'select', 'options' => self::APR],
                        ['key' => 'left_findings', 'ear' => 'left', 'label' => 'Left ear', 'type' => 'checks', 'options' => self::OTOSCOPY],
                        ['key' => 'left_notes', 'ear' => 'left', 'label' => 'Left ear, other', 'type' => 'textarea'],
                        ['key' => 'left_apr', 'ear' => 'left', 'label' => 'Auropalpebral reflex, left', 'type' => 'select', 'options' => self::APR],
                    ]],
                ],
            ],

            'tuning_fork' => [
                'label' => 'Tuning Fork Tests',
                'group' => 'tf',
                'intro' => 'Rinne and Weber, with Bing and Schwabach when done. Leave a test empty if it was not done.',
                'settings' => ['frequency'],
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'frequency', 'label' => 'Fork frequency', 'type' => 'select', 'options' => ['256' => '256 Hz', '512' => '512 Hz', '1024' => '1024 Hz'], 'default' => 512],
                        ['key' => 'weber', 'label' => 'Weber', 'type' => 'select', 'options' => [
                            'central' => 'Central', 'right' => 'Lateralised to right', 'left' => 'Lateralised to left', 'not_heard' => 'Not heard', 'not_tested' => 'Not tested',
                        ]],
                    ]],
                    ['type' => 'grid', 'key' => 'results', 'row_label' => 'Ear', 'rows' => self::EARS, 'columns' => [
                        ['key' => 'rinne', 'label' => 'Rinne', 'type' => 'select', 'options' => ['positive' => 'Positive', 'negative' => 'Negative', 'false_negative' => 'False negative', 'not_tested' => 'Not tested']],
                        ['key' => 'bing', 'label' => 'Bing', 'type' => 'select', 'options' => ['positive' => 'Positive', 'negative' => 'Negative', 'not_tested' => 'Not tested']],
                        ['key' => 'schwabach', 'label' => 'Schwabach', 'type' => 'select', 'options' => ['normal' => 'Normal', 'prolonged' => 'Prolonged', 'shortened' => 'Shortened', 'not_tested' => 'Not tested']],
                    ]],
                ],
            ],

            'speech_table' => [
                'label' => 'Speech table',
                'group' => 'speech',
                'intro' => 'Speech recognition / detection thresholds and word recognition scores.',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'material', 'label' => 'Material / word list', 'type' => 'text'],
                        ['key' => 'presentation', 'label' => 'Presentation', 'type' => 'select', 'options' => ['recorded' => 'Recorded', 'mlv' => 'Monitored live voice']],
                        ['key' => 'transducer', 'label' => 'Transducer', 'type' => 'select', 'options' => self::TRANSDUCERS],
                    ]],
                    ['type' => 'grid', 'key' => 'results', 'row_label' => 'Ear', 'rows' => ['right' => 'Right', 'left' => 'Left', 'binaural' => 'Binaural / FF'], 'columns' => [
                        ['key' => 'srt', 'label' => 'SRT', 'unit' => 'dB HL', 'type' => 'number', 'min' => -10, 'max' => 120],
                        ['key' => 'sdt', 'label' => 'SDT', 'unit' => 'dB HL', 'type' => 'number', 'min' => -10, 'max' => 120],
                        ['key' => 'wrs', 'label' => 'WRS', 'unit' => '%', 'type' => 'number', 'min' => 0, 'max' => 100],
                        ['key' => 'wrs_level', 'label' => 'WRS at', 'unit' => 'dB HL', 'type' => 'number', 'min' => -10, 'max' => 120],
                        ['key' => 'masking', 'label' => 'Masking', 'unit' => 'dB', 'type' => 'number', 'min' => 0, 'max' => 120],
                        ['key' => 'mcl', 'label' => 'MCL', 'unit' => 'dB HL', 'type' => 'number', 'min' => -10, 'max' => 120],
                        ['key' => 'ucl', 'label' => 'UCL', 'unit' => 'dB HL', 'type' => 'number', 'min' => -10, 'max' => 120],
                    ]],
                ],
            ],

            'speech_graph' => [
                'label' => 'Speech graph',
                'group' => 'speech',
                'intro' => 'Performance-intensity function: % correct at each presentation level.',
                'chart' => 'speech',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'material', 'label' => 'Material / word list', 'type' => 'text'],
                        ['key' => 'transducer', 'label' => 'Transducer', 'type' => 'select', 'options' => self::TRANSDUCERS],
                    ]],
                    ['type' => 'list', 'key' => 'points', 'title' => 'Measured points', 'max' => 60, 'columns' => [
                        ['key' => 'condition', 'label' => 'Condition', 'type' => 'select', 'options' => self::SPEECH_CONDITIONS],
                        ['key' => 'level', 'label' => 'Level', 'unit' => 'dB HL', 'type' => 'number', 'min' => -10, 'max' => 120],
                        ['key' => 'score', 'label' => 'Score', 'unit' => '%', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ]],
                ],
            ],

            'wr_comments' => [
                'label' => 'WR comments',
                'group' => 'speech',
                'intro' => 'Word recognition observations per ear.',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'right', 'label' => 'Right ear', 'type' => 'textarea'],
                        ['key' => 'left', 'label' => 'Left ear', 'type' => 'textarea'],
                        ['key' => 'general', 'label' => 'General comments', 'type' => 'textarea'],
                        ['key' => 'reliability', 'label' => 'Reliability', 'type' => 'select', 'options' => ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor']],
                    ]],
                ],
            ],

            'mld' => [
                'label' => 'MLD',
                'group' => 'speech',
                'intro' => 'Masking level difference: S0N0 threshold minus SπN0 threshold.',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'stimulus', 'label' => 'Stimulus', 'type' => 'select', 'options' => ['tone' => 'Pure tone', 'speech' => 'Speech (spondees)']],
                        ['key' => 'frequency', 'label' => 'Frequency', 'unit' => 'Hz', 'type' => 'select', 'options' => ['250' => '250 Hz', '500' => '500 Hz', '1000' => '1000 Hz']],
                        ['key' => 'noise_level', 'label' => 'Noise level', 'unit' => 'dB', 'type' => 'number', 'min' => 0, 'max' => 110],
                        ['key' => 'so_no', 'label' => 'S0N0 threshold', 'unit' => 'dB', 'type' => 'number', 'min' => -30, 'max' => 120],
                        ['key' => 'spi_no', 'label' => 'SπN0 threshold', 'unit' => 'dB', 'type' => 'number', 'min' => -30, 'max' => 120],
                        ['key' => 'mld', 'label' => 'MLD', 'unit' => 'dB', 'type' => 'computed', 'compute' => 'mld'],
                        ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
                    ]],
                ],
            ],

            'sisi' => [
                'label' => 'SISI',
                'group' => 'speech',
                'intro' => 'Short Increment Sensitivity Index: 20 one-dB increments at 20 dB SL; score = increments heard × 5.',
                'sections' => [
                    ['type' => 'grid', 'key' => 'results', 'ears' => true, 'row_label' => 'Frequency', 'rows' => ['500' => '500 Hz', '1000' => '1 kHz', '2000' => '2 kHz', '4000' => '4 kHz'], 'columns' => [
                        ['key' => 'level', 'label' => 'Carrier', 'unit' => 'dB HL', 'type' => 'number', 'min' => 0, 'max' => 120],
                        ['key' => 'heard', 'label' => 'Heard', 'unit' => '/ 20', 'type' => 'number', 'min' => 0, 'max' => 20],
                        ['key' => 'score', 'label' => 'Score', 'unit' => '%', 'type' => 'computed', 'compute' => 'sisi_score'],
                        ['key' => 'result', 'label' => 'Result', 'type' => 'computed', 'compute' => 'sisi_result'],
                    ]],
                ],
            ],

            'quicksin' => [
                'label' => 'QuickSIN',
                'group' => 'speech',
                'intro' => 'SNR loss = 25.5 − words correct (out of 30) per list; averaged over the lists given.',
                'summary' => 'quicksin',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'condition', 'label' => 'Condition', 'type' => 'select', 'options' => self::SPEECH_CONDITIONS],
                        ['key' => 'level', 'label' => 'Presentation level', 'unit' => 'dB HL', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ]],
                    ['type' => 'list', 'key' => 'lists', 'title' => 'Lists', 'max' => 12, 'columns' => [
                        ['key' => 'list', 'label' => 'List no.', 'type' => 'number', 'min' => 1, 'max' => 18],
                        ['key' => 'correct', 'label' => 'Words correct', 'unit' => '/ 30', 'type' => 'number', 'min' => 0, 'max' => 30],
                        ['key' => 'snr_loss', 'label' => 'SNR loss', 'unit' => 'dB', 'type' => 'computed', 'compute' => 'snr_loss'],
                    ]],
                ],
            ],

            'dpoae' => [
                'label' => 'DPOAE',
                'group' => 'oae',
                'intro' => 'Distortion product OAEs by f2. A band passes when DP − noise ≥ the SNR criterion.',
                'chart' => 'dpgram',
                'summary' => 'oae_bands',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'l1', 'label' => 'L1', 'unit' => 'dB SPL', 'type' => 'number', 'min' => 30, 'max' => 80],
                        ['key' => 'l2', 'label' => 'L2', 'unit' => 'dB SPL', 'type' => 'number', 'min' => 30, 'max' => 80],
                        ['key' => 'ratio', 'label' => 'f2/f1 ratio', 'type' => 'number', 'min' => 1, 'max' => 1.5, 'step' => 0.01],
                        ['key' => 'snr_criterion', 'label' => 'SNR criterion', 'unit' => 'dB', 'type' => 'number', 'min' => 0, 'max' => 20],
                    ]],
                    ['type' => 'grid', 'key' => 'bands', 'ears' => true, 'row_label' => 'f2', 'rows' => ['1000' => '1 kHz', '1500' => '1.5 kHz', '2000' => '2 kHz', '3000' => '3 kHz', '4000' => '4 kHz', '6000' => '6 kHz', '8000' => '8 kHz'], 'columns' => [
                        ['key' => 'dp', 'label' => 'DP', 'unit' => 'dB SPL', 'type' => 'number', 'min' => -40, 'max' => 60, 'step' => 0.1],
                        ['key' => 'noise', 'label' => 'Noise', 'unit' => 'dB SPL', 'type' => 'number', 'min' => -40, 'max' => 60, 'step' => 0.1],
                        ['key' => 'snr', 'label' => 'SNR', 'unit' => 'dB', 'type' => 'computed', 'compute' => 'snr'],
                        ['key' => 'pass', 'label' => 'Pass', 'type' => 'computed', 'compute' => 'band_pass'],
                    ]],
                    ['type' => 'grid', 'key' => 'summary', 'title' => 'Result', 'row_label' => 'Ear', 'rows' => self::EARS, 'columns' => [
                        ['key' => 'result', 'label' => 'Overall', 'type' => 'select', 'options' => self::RESULT],
                        ['key' => 'notes', 'label' => 'Notes', 'type' => 'text'],
                    ]],
                ],
            ],

            'teoae' => [
                'label' => 'TEOAE',
                'group' => 'oae',
                'intro' => 'Transient-evoked OAEs per half-octave band, with reproducibility and probe stability.',
                'summary' => 'oae_bands',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'stimulus', 'label' => 'Stimulus', 'type' => 'select', 'options' => ['nonlinear' => 'Non-linear click', 'linear' => 'Linear click']],
                        ['key' => 'level', 'label' => 'Stimulus level', 'unit' => 'dB peSPL', 'type' => 'number', 'min' => 50, 'max' => 100],
                        ['key' => 'snr_criterion', 'label' => 'SNR criterion', 'unit' => 'dB', 'type' => 'number', 'min' => 0, 'max' => 20],
                    ]],
                    ['type' => 'grid', 'key' => 'bands', 'ears' => true, 'row_label' => 'Band', 'rows' => ['1000' => '1 kHz', '1500' => '1.5 kHz', '2000' => '2 kHz', '3000' => '3 kHz', '4000' => '4 kHz'], 'columns' => [
                        ['key' => 'oae', 'label' => 'OAE', 'unit' => 'dB SPL', 'type' => 'number', 'min' => -40, 'max' => 60, 'step' => 0.1],
                        ['key' => 'noise', 'label' => 'Noise', 'unit' => 'dB SPL', 'type' => 'number', 'min' => -40, 'max' => 60, 'step' => 0.1],
                        ['key' => 'snr', 'label' => 'SNR', 'unit' => 'dB', 'type' => 'computed', 'compute' => 'snr'],
                        ['key' => 'pass', 'label' => 'Pass', 'type' => 'computed', 'compute' => 'band_pass'],
                    ]],
                    ['type' => 'grid', 'key' => 'summary', 'title' => 'Result', 'row_label' => 'Ear', 'rows' => self::EARS, 'columns' => [
                        ['key' => 'reproducibility', 'label' => 'Reproducibility', 'unit' => '%', 'type' => 'number', 'min' => 0, 'max' => 100],
                        ['key' => 'stability', 'label' => 'Stability', 'unit' => '%', 'type' => 'number', 'min' => 0, 'max' => 100],
                        ['key' => 'result', 'label' => 'Overall', 'type' => 'select', 'options' => self::RESULT],
                    ]],
                ],
            ],

            'abris' => [
                'label' => 'ABR',
                'group' => 'abr',
                'intro' => 'Automated ABR screening result per ear.',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'protocol', 'label' => 'Protocol / device', 'type' => 'text'],
                        ['key' => 'state', 'label' => 'Patient state', 'type' => 'select', 'options' => ['asleep' => 'Asleep', 'quiet' => 'Awake, quiet', 'restless' => 'Restless']],
                    ]],
                    ['type' => 'grid', 'key' => 'results', 'row_label' => 'Ear', 'rows' => self::EARS, 'columns' => [
                        ['key' => 'result', 'label' => 'Result', 'type' => 'select', 'options' => self::RESULT],
                        ['key' => 'level', 'label' => 'Stimulus', 'unit' => 'dB nHL', 'type' => 'number', 'min' => 0, 'max' => 90],
                        ['key' => 'time', 'label' => 'Test time', 'unit' => 's', 'type' => 'number', 'min' => 0, 'max' => 3600],
                        ['key' => 'artifacts', 'label' => 'Artifacts', 'unit' => '%', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ]],
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
                    ]],
                ],
            ],

            'rem' => [
                'label' => 'REM',
                'group' => 'rem',
                'intro' => 'Real-ear measurements per ear. Enter dB SPL (REAR/MPO) or dB gain (REUG/REIG/target).',
                'chart' => 'rem',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'rationale', 'label' => 'Prescription', 'type' => 'select', 'options' => ['nal_nl2' => 'NAL-NL2', 'nal_nl1' => 'NAL-NL1', 'dsl_v5' => 'DSL v5.0', 'manufacturer' => 'Manufacturer']],
                        ['key' => 'signal', 'label' => 'Test signal', 'type' => 'select', 'options' => ['ists' => 'ISTS', 'speech' => 'Live speech', 'pink' => 'Pink noise', 'swept' => 'Swept tone']],
                        ['key' => 'right_device', 'label' => 'Right hearing aid', 'type' => 'text'],
                        ['key' => 'left_device', 'label' => 'Left hearing aid', 'type' => 'text'],
                    ]],
                    ['type' => 'grid', 'key' => 'curves', 'ears' => true, 'row_label' => 'Curve', 'rows' => self::REM_CURVES,
                        'columns' => array_map(fn (int $f) => ['key' => (string) $f, 'label' => $f >= 1000 ? ($f / 1000).'k' : (string) $f, 'type' => 'number', 'min' => -20, 'max' => 140], self::REM_FREQUENCIES)],
                ],
            ],

            'hit' => [
                'label' => 'HIT',
                'group' => 'hit',
                'intro' => 'Hearing instrument test (2 cc coupler) per aid.',
                'sections' => [
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'standard', 'label' => 'Standard', 'type' => 'select', 'options' => ['ansi_s322' => 'ANSI S3.22', 'iec_60118_7' => 'IEC 60118-7']],
                        ['key' => 'coupler', 'label' => 'Coupler', 'type' => 'select', 'options' => ['ha1' => '2 cc HA-1', 'ha2' => '2 cc HA-2', 'ear_sim' => 'Ear simulator']],
                        ['key' => 'right_device', 'label' => 'Right aid (make / model / serial)', 'type' => 'text'],
                        ['key' => 'left_device', 'label' => 'Left aid (make / model / serial)', 'type' => 'text'],
                    ]],
                    ['type' => 'grid', 'key' => 'specs', 'row_label' => 'Measurement', 'rows' => [
                        'ospl90_max' => 'OSPL90 max (dB SPL)', 'ospl90_hfa' => 'OSPL90 HFA (dB SPL)', 'fog_max' => 'Full-on gain max (dB)',
                        'fog_hfa' => 'Full-on gain HFA (dB)', 'rtg' => 'Reference test gain (dB)', 'range_low' => 'Frequency range low (Hz)',
                        'range_high' => 'Frequency range high (Hz)', 'ein' => 'Equivalent input noise (dB SPL)', 'thd_500' => 'THD 500 Hz (%)',
                        'thd_800' => 'THD 800 Hz (%)', 'thd_1600' => 'THD 1600 Hz (%)', 'battery' => 'Battery current (mA)',
                    ], 'columns' => [
                        ['key' => 'right', 'label' => 'Right', 'type' => 'number', 'min' => -50, 'max' => 20000, 'step' => 0.1],
                        ['key' => 'left', 'label' => 'Left', 'type' => 'number', 'min' => -50, 'max' => 20000, 'step' => 0.1],
                    ]],
                    ['type' => 'fields', 'fields' => [
                        ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
                    ]],
                ],
            ],

            'video_otoscopy' => [
                'label' => 'Video Otoscopy',
                'group' => 'vo',
                'intro' => 'Upload otoscope captures for each ear. Findings are entered on the Otoscopic tab and printed with the pictures.',
                'sections' => [
                    ['type' => 'images', 'key' => 'images', 'max' => 4],
                    ['type' => 'fields', 'ears' => true, 'fields' => [
                        ['key' => 'right_notes', 'ear' => 'right', 'label' => 'Right ear notes', 'type' => 'textarea'],
                        ['key' => 'left_notes', 'ear' => 'left', 'label' => 'Left ear notes', 'type' => 'textarea'],
                    ]],
                ],
            ],
        ];
    }

    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException("Unknown module [{$key}].");
    }

    public static function exists(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function groupOf(string $module): string
    {
        return self::get($module)['group'];
    }

    /** Laravel validation rules for a payload, keyed by dotted path. */
    public static function rules(string $key): array
    {
        $rules = [];

        foreach (self::get($key)['sections'] as $section) {
            match ($section['type']) {
                'fields' => collect($section['fields'])->each(function ($field) use (&$rules) {
                    $rules = [...$rules, ...self::inputRules($field['key'], $field)];
                }),
                'grid' => self::gridRules($section, $rules),
                'list' => (function () use ($section, &$rules) {
                    $rules[$section['key']] = ['nullable', 'array', 'max:'.($section['max'] ?? 50)];
                    foreach ($section['columns'] as $column) {
                        $rules = [...$rules, ...self::inputRules("{$section['key']}.*.{$column['key']}", $column)];
                    }
                })(),
                'images' => (function () use ($section, &$rules) {
                    foreach (array_keys(self::EARS) as $ear) {
                        $rules["{$section['key']}.{$ear}"] = ['nullable', 'array', 'max:'.$section['max']];
                        $rules["{$section['key']}.{$ear}.*"] = ['string', 'max:255'];
                    }
                })(),
            };
        }

        return $rules;
    }

    private static function gridRules(array $section, array &$rules): void
    {
        $prefixes = ($section['ears'] ?? false) ? array_map(fn ($ear) => "{$section['key']}.{$ear}", array_keys(self::EARS)) : [$section['key']];

        foreach ($prefixes as $prefix) {
            foreach (array_keys($section['rows']) as $row) {
                foreach ($section['columns'] as $column) {
                    $rules = [...$rules, ...self::inputRules("{$prefix}.{$row}.{$column['key']}", $column)];
                }
            }
        }
    }

    private static function inputRules(string $path, array $input): array
    {
        return match ($input['type']) {
            'computed' => [],
            'number' => [$path => ['nullable', 'numeric', 'between:'.$input['min'].','.$input['max']]],
            'select' => [$path => ['nullable', 'in:'.implode(',', array_map('strval', array_keys($input['options'])))]],
            'checks' => [$path => ['nullable', 'array'], "{$path}.*" => ['in:'.implode(',', array_keys($input['options']))]],
            'textarea' => [$path => ['nullable', 'string', 'max:5000']],
            default => [$path => ['nullable', 'string', 'max:255']],
        };
    }

    /** Drop empty strings / nulls / empty arrays so "has data" is meaningful and payloads stay small. */
    public static function clean(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = self::clean($value);
                if ($value === []) {
                    continue;
                }
            } elseif ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            } elseif (is_string($value) && is_numeric($value)) {
                $value = preg_match('/^-?\d+$/', $value) ? (int) $value : (float) $value;
            }

            $out[$key] = $value;
        }

        return $out;
    }

    /** Lists keep their row order, but rows whose cells are all empty disappear. */
    public static function cleanPayload(string $key, array $data): array
    {
        $data = self::clean($data);

        foreach (self::get($key)['sections'] as $section) {
            if ($section['type'] === 'list' && isset($data[$section['key']])) {
                $data[$section['key']] = array_values($data[$section['key']]);
            }
        }

        return array_diff(array_keys($data), self::get($key)['settings'] ?? []) === [] ? [] : $data;
    }

    /** Does a payload hold a result, beyond settings and "not tested"? */
    public static function hasResults(string $key, array $data): bool
    {
        $results = array_diff_key($data, array_flip(self::get($key)['settings'] ?? []));

        return collect(\Illuminate\Support\Arr::dot($results))
            ->contains(fn ($v) => $v !== null && $v !== '' && $v !== [] && $v !== 'not_tested');
    }

    /** Values a new, empty form starts with. */
    public static function defaults(string $key): array
    {
        return collect(self::get($key)['sections'])->where('type', 'fields')->flatMap(fn ($s) => $s['fields'])
            // Tick boxes need a list to add to, also when nothing is ticked.
            ->map(fn ($f) => $f['type'] === 'checks' ? [...$f, 'default' => []] : $f)
            ->filter(fn ($f) => isset($f['default']))->mapWithKeys(fn ($f) => [$f['key'] => $f['default']])->all();
    }

    /** One ear's otoscopy as printed: "Clear Canal, intact T.M", then what was typed. */
    public static function otoscopyText(array $data, string $ear): string
    {
        $ticked = array_values(array_intersect_key(self::OTOSCOPY, array_flip((array) ($data["{$ear}_findings"] ?? []))));

        return collect($ticked)
            ->map(fn (string $text, int $i) => $i > 0 && preg_match('/^[A-Z][a-z]/', $text) ? lcfirst($text) : $text)
            ->push(trim((string) ($data["{$ear}_notes"] ?? '')))->filter()->implode(', ');
    }
}
