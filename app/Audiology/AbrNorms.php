<?php

namespace App\Audiology;

use Illuminate\Support\Carbon;

/**
 * Normal ABR wave times by level, age and stimulus rate, for insert earphones.
 *
 * Source: PATH MEDICAL "ABR latency norm values", rev. 01 (10 to 80 dB nHL, 10 to 90 Hz).
 * There the other ages only shift the newborn times, and each Hz adds 0.01 ms.
 */
final class AbrNorms
{
    public const AGES = [
        'newborn' => 'Newborn', '2m' => '2 months', '6m' => '6 months', '12m' => '12 months', 'adult' => 'Adult',
    ];

    /** Earlier than a newborn's waves by this much, in 1/100 ms. */
    private const EARLIER = ['newborn' => 0, '2m' => 32, '6m' => 33, '12m' => 69];

    /** 1/100 ms at 20 Hz: stimulus => wave => level => [from, to] */
    private const NEWBORN = [
        'click' => [
            'I' => [50 => [299, 435], 55 => [281, 401], 60 => [261, 369], 65 => [265, 361], 70 => [269, 353], 75 => [267, 351], 80 => [265, 349]],
            'III' => [20 => [605, 845], 25 => [597, 813], 30 => [588, 784], 35 => [570, 742], 40 => [551, 703], 45 => [536, 676], 50 => [520, 652], 55 => [506, 606], 60 => [492, 560], 65 => [483, 543], 70 => [475, 527], 75 => [472, 528], 80 => [469, 529]],
            'V' => [10 => [908, 1040], 15 => [869, 1005], 20 => [828, 972], 25 => [798, 946], 30 => [767, 923], 35 => [750, 894], 40 => [732, 868], 45 => [715, 839], 50 => [696, 812], 55 => [685, 789], 60 => [672, 768], 65 => [664, 748], 70 => [655, 731], 75 => [650, 726], 80 => [643, 723]],
        ],
        'chirp' => [
            'III' => [30 => [757, 909], 35 => [711, 851], 40 => [663, 795], 45 => [633, 773], 50 => [604, 752], 55 => [566, 718], 60 => [528, 684], 65 => [516, 664], 70 => [505, 645], 75 => [499, 639], 80 => [493, 633]],
            'V' => [10 => [1014, 1234], 15 => [991, 1187], 20 => [967, 1143], 25 => [938, 1102], 30 => [910, 1062], 35 => [866, 1010], 40 => [821, 961], 45 => [795, 935], 50 => [769, 909], 55 => [741, 881], 60 => [711, 855], 65 => [695, 823], 70 => [680, 792], 75 => [675, 787], 80 => [670, 782]],
        ],
    ];

    private const ADULT = [
        'click' => [
            'I' => [50 => [184, 320], 55 => [166, 286], 60 => [146, 254], 65 => [150, 246], 70 => [154, 238], 75 => [152, 236], 80 => [150, 234]],
            'III' => [20 => [510, 710], 25 => [492, 688], 30 => [473, 669], 35 => [455, 627], 40 => [436, 588], 45 => [421, 561], 50 => [405, 537], 55 => [391, 491], 60 => [377, 445], 65 => [368, 428], 70 => [360, 412], 75 => [357, 413], 80 => [354, 414]],
            'V' => [10 => [793, 925], 15 => [754, 890], 20 => [713, 857], 25 => [683, 831], 30 => [652, 808], 35 => [635, 779], 40 => [617, 753], 45 => [600, 724], 50 => [581, 697], 55 => [570, 674], 60 => [557, 653], 65 => [549, 633], 70 => [540, 616], 75 => [535, 611], 80 => [528, 608]],
        ],
        'chirp' => [
            'III' => [30 => [642, 794], 35 => [596, 736], 40 => [548, 680], 45 => [518, 658], 50 => [489, 637], 55 => [451, 603], 60 => [413, 569], 65 => [401, 549], 70 => [390, 530], 75 => [384, 524], 80 => [378, 518]],
            'V' => [10 => [899, 1119], 15 => [876, 1072], 20 => [852, 1028], 25 => [823, 987], 30 => [795, 947], 35 => [751, 895], 40 => [706, 846], 45 => [680, 820], 50 => [654, 794], 55 => [626, 766], 60 => [596, 740], 65 => [580, 708], 70 => [565, 677], 75 => [560, 672], 80 => [555, 667]],
        ],
    ];

    /** The table for a client on the day of the test. From 18 months on the waves are as early as an adult's. */
    public static function ageGroup(?Carbon $birthDate, Carbon $testedAt): string
    {
        $months = $birthDate ? $birthDate->diffInMonths($testedAt) : 999;

        return match (true) {
            $months < 1 => 'newborn',
            $months < 4 => '2m',
            $months < 9 => '6m',
            $months < 18 => '12m',
            default => 'adult',
        };
    }

    /** @return array{0: float, 1: float}|null normal time in ms; null where nothing is published */
    public static function range(string $stimulus, string $wave, int $level, string $age, float $rateHz): ?array
    {
        $range = ($age === 'adult' ? self::ADULT : self::NEWBORN)[$stimulus][$wave][$level] ?? null;
        if ($range === null) {
            return null;
        }
        $shift = round(min(90, max(10, $rateHz))) - 20 - ($age === 'adult' ? 0 : self::EARLIER[$age]);

        return [round(($range[0] + $shift) / 100, 2), round(($range[1] + $shift) / 100, 2)];
    }
}
