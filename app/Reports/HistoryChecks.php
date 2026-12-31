<?php

namespace App\Reports;

use App\Models\Lab;
use Illuminate\Support\Str;

/**
 * The Yes / No checks above "History and complaint" on the Report tab. Each lab has its own,
 * in groups, in settings_json under "history_checks". A new lab starts with the defaults.
 *
 * A check: id, label, yes (sentence), no (sentence), ear (ask for the ear), choices (lists of
 * words to click, one can be on per list), time (a field for how long or how often), all_no
 * (answered by "All others No"), hidden. "[ear]" in the Yes sentence is where right, left or B/L
 * goes; without it, that is right after "H/O". The sentences are put together in
 * resources/js/history-text.js.
 */
final class HistoryChecks
{
    public const SETTING = 'history_checks';

    public const EAR = '[ear]';

    public const MAX_GROUPS = 20;

    public const MAX_CHECKS = 40;

    public const MAX_LISTS = 6;

    public const MAX_CHOICES = 10;

    public const CHOICE_LENGTH = 60;

    /** Suggested in the field for how long or how often. */
    public const TIMES = [
        'at times', 'all the time', 'since birth', 'since childhood', 'since few days', 'since 1 month', 'since 6 months',
        'since 1 year', 'since 2 years', 'since 3 years', 'since 5 years', 'since 10 years', 'since few years',
    ];

    /** @return list<array{id: string, name: string, checks: list<array>}> */
    public static function forLab(Lab $lab): array
    {
        $own = $lab->setting(self::SETTING);

        return is_array($own) ? $own : self::defaults();
    }

    /** What the Report tab offers: no hidden checks, no empty groups. */
    public static function offered(Lab $lab): array
    {
        return collect(self::forLab($lab))
            ->map(fn (array $group) => [...$group, 'checks' => collect($group['checks'])->reject(fn ($check) => $check['hidden'])->values()->all()])
            ->filter(fn (array $group) => $group['checks'] !== [])->values()->all();
    }

    public static function save(Lab $lab, array $groups): void
    {
        $lab->update(['settings_json' => [...$lab->settings_json ?? [], self::SETTING => $groups]]);
    }

    /**
     * One complete check. Sentences left empty are made from the label.
     *
     * @param  string  $choices  see choices()
     */
    public static function check(string $label, string $yes = '', string $no = '', bool $ear = false, string $choices = '', bool $time = false, bool $allNo = true, bool $hidden = false, ?string $id = null): array
    {
        $yes = self::sentence($yes) ?: self::suggestYes($label, $ear);

        return [
            'id' => $id ?? 'c'.Str::lower(Str::random(9)),
            'label' => self::squish($label),
            'yes' => $ear ? $yes : self::withoutEar($yes),
            'no' => self::sentence($no) ?: self::suggestNo($label),
            'ear' => $ear, 'choices' => self::choices($choices), 'time' => $time, 'all_no' => $allNo, 'hidden' => $hidden,
        ];
    }

    /**
     * "at times / continuous" on one line and "pulsatile / non pulsatile" on the next:
     * two lists, and one choice of each can be on.
     *
     * @return list<list<string>>
     */
    public static function choices(string $text): array
    {
        return collect(preg_split('/\R/u', $text))
            ->map(fn (string $line) => collect(explode('/', $line))
                ->map(fn (string $choice) => rtrim(self::inSentence($choice), ',;'))->filter()->unique()->values()->all())
            ->filter()->values()->all();
    }

    /** The other way round, for the settings. */
    public static function choicesText(array $lists): string
    {
        return implode("\n", array_map(fn (array $list) => implode(' / ', $list), $lists));
    }

    public static function suggestYes(string $label, bool $ear): string
    {
        return 'H/O '.($ear ? self::EAR.' ' : '').self::inSentence($label).'.';
    }

    public static function suggestNo(string $label): string
    {
        return 'No H/O '.self::inSentence($label).'.';
    }

    /** Is it clear where right, left or B/L goes in this Yes sentence? */
    public static function hasPlaceForEar(string $yes): bool
    {
        return trim($yes) === '' || str_contains($yes, self::EAR) || str_starts_with(trim($yes), 'H/O ');
    }

    /** The Yes sentence as it reads when no ear is chosen. */
    public static function withoutEar(string $yes): string
    {
        return Str::ucfirst(self::squish(str_replace(self::EAR, '', $yes)));
    }

    /**
     * The answers sent by the Report tab, without anything that isn't one, and without those
     * whose sentence is no longer in the text.
     *
     * @return array<string, array{answer: string, ear: ?string, choices: list<string>, time: string, text: string}>
     */
    public static function answers(array $answers, string $text): array
    {
        return collect($answers)->take(self::MAX_GROUPS * self::MAX_CHECKS)
            ->filter(fn ($a, $id) => is_array($a) && preg_match('/^[a-z0-9_]{1,40}$/', (string) $id) && in_array($a['answer'] ?? null, ['yes', 'no'], true)
                && is_string($a['text'] ?? null) && $a['text'] !== '' && str_contains($text, $a['text']))
            ->map(fn (array $a) => [
                'answer' => $a['answer'],
                'ear' => in_array($a['ear'] ?? null, ['right', 'left', 'both'], true) ? $a['ear'] : null,
                'choices' => collect((array) ($a['choices'] ?? []))->filter(fn ($c) => is_string($c) && mb_strlen($c) <= self::CHOICE_LENGTH)->take(self::MAX_LISTS)->values()->all(),
                'time' => is_string($a['time'] ?? null) ? Str::limit($a['time'], 60, '') : '',
                'text' => $a['text'],
            ])->all();
    }

    public static function defaults(): array
    {
        $groups = [
            'hearing' => ['Hearing', [
                'decreased_hearing' => self::check('Decreased hearing', ear: true, choices: 'since few years', time: true),
                'sudden_loss' => self::check('Sudden hearing loss', ear: true, time: true),
                'tinnitus' => self::check('Tinnitus', ear: true, choices: "at times / continuous\npulsatile / non pulsatile", time: true),
                'speech_understanding' => self::check('Difficulty understanding speech', time: true),
                'family_loss' => self::check('Family H/O hearing loss', 'Family H/O hearing loss.', 'No family H/O hearing loss.'),
                'noise' => self::check('Noise exposure', time: true),
            ]],
            'ear' => ['Ear', [
                'discharge' => self::check('Ear discharge', ear: true, time: true),
                'earache' => self::check('Earache', ear: true, time: true),
                'itching' => self::check('Itching', 'H/O [ear] ear itching.', 'No H/O ear itching.', ear: true, time: true),
                'blocked' => self::check('Blocked ear', ear: true, time: true),
                'wax' => self::check('Ear wax', ear: true),
                'surgery' => self::check('Ear surgery', ear: true),
            ]],
            'balance' => ['Balance', [
                'vertigo' => self::check('Vertigo', choices: 'lasting for few seconds / lasting for few seconds to minutes / lasting for hours', time: true),
                'imbalance' => self::check('Imbalance', time: true),
                'nausea' => self::check('Nausea or vomiting', time: true),
            ]],
            'medical' => ['Medical history', [
                'diabetes' => self::check('Diabetes', time: true),
                'hypertension' => self::check('Hypertension', time: true),
                'head_injury' => self::check('Head injury'),
                'ototoxic' => self::check('Ototoxic medicines', 'H/O use of ototoxic medicines.', 'No H/O use of ototoxic medicines.', time: true),
                'meningitis' => self::check('Meningitis'),
                'allergy' => self::check('Flu or nasal allergy', time: true),
                'facial_weakness' => self::check('Facial weakness', time: true),
            ]],
            'children' => ['Children', [
                'speech_delay' => self::check('Speech delay'),
                'cousin_marriage' => self::check('Cousin marriage of parents'),
                'premature' => self::check('Premature birth'),
                'low_weight' => self::check('Low birth weight'),
                'asphyxia' => self::check('Birth asphyxia'),
                'jaundice' => self::check('Neonatal jaundice'),
                'nicu' => self::check('NICU stay', time: true),
                'no_response' => self::check('No response to sounds', 'No response to sounds.', 'Responds to sounds.'),
                // Yes is the good answer here, so it isn't answered No together with the others.
                'arousal' => self::check('Arousal on loud sounds', 'H/O arousal on making loud sounds.', 'No H/O arousal on making loud sounds.', allNo: false),
            ]],
            'hearing_aids' => ['Hearing aids', [
                'uses_aids' => self::check('Uses hearing aids', 'Using [ear] hearing aids.', 'Not using hearing aids.', ear: true, time: true),
                // "No benefit" must not be written for someone who has no hearing aids.
                'aid_benefit' => self::check('Benefit from hearing aids', 'Good benefit from hearing aids.', 'No benefit from hearing aids.', allNo: false),
            ]],
        ];

        return collect($groups)->map(fn (array $group, string $id) => [
            'id' => $id, 'name' => $group[0],
            'checks' => collect($group[1])->map(fn (array $check, string $checkId) => [...$check, 'id' => $checkId])->values()->all(),
        ])->values()->all();
    }

    /** "Tinnitus" → "tinnitus", but "NICU stay" stays. */
    private static function inSentence(string $label): string
    {
        $label = rtrim(self::squish($label), '.');

        return preg_match('/^\p{Lu}(\p{Lu}|\W|\d)/u', $label) ? $label : Str::lcfirst($label);
    }

    private static function sentence(string $text): string
    {
        $text = self::squish($text);

        return $text === '' || preg_match('/[.!?]$/', $text) ? $text : $text.'.';
    }

    private static function squish(string $text): string
    {
        return Str::squish($text);
    }
}
