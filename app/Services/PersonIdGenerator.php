<?php

namespace App\Services;

use App\Models\Lab;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Support\Carbon;

/**
 * Person IDs follow the clinic's OtoAccess convention: DDMMYY of registration
 * plus a per-lab daily counter, e.g. 20122601 = 20 Dec 2026, first patient.
 * The counter is two digits and simply grows past 99.
 *
 * A clinic's laptop counts from 501, so that it never gives a number the website gives to
 * someone else while there is no internet.
 */
class PersonIdGenerator
{
    private const LAPTOP_START = 501;

    public function next(Lab|int $lab, ?Carbon $date = null): string
    {
        $labId = $lab instanceof Lab ? $lab->id : $lab;
        $prefix = ($date ?? ClinicClock::now())->format('dmy');

        $taken = Patient::withoutGlobalScopes()
            ->where('lab_id', $labId)
            ->where(fn ($q) => $q->where('person_id', 'like', $prefix.'%')->orWhere('previous_ids', 'like', "%,{$prefix}%"))
            ->get(['id', 'person_id', 'previous_ids'])
            // A number a joined client had before still stands on reports and in the Sentiero.
            ->flatMap(fn (Patient $p) => [$p->person_id, ...$p->previousIds()])
            ->filter(fn (string $id) => str_starts_with($id, $prefix))
            ->map(fn (string $id) => substr($id, strlen($prefix)))
            ->filter(fn (string $suffix) => ctype_digit($suffix))
            ->map(fn (string $suffix) => (int) $suffix)
            ->filter(fn (int $n) => \App\Offline\Laptop::is() === ($n >= self::LAPTOP_START));

        $counter = ($taken->max() ?? (\App\Offline\Laptop::is() ? self::LAPTOP_START - 1 : 0)) + 1;

        return $prefix.str_pad((string) $counter, 2, '0', STR_PAD_LEFT);
    }
}
