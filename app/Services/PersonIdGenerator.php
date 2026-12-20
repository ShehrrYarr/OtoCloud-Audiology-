<?php

namespace App\Services;

use App\Models\Lab;
use App\Models\Patient;
use Illuminate\Support\Carbon;

/**
 * Person IDs follow the clinic's OtoAccess convention: DDMMYY of registration
 * plus a per-lab daily counter, e.g. 20122601 = 20 Dec 2026, first patient.
 * The counter is two digits and simply grows past 99.
 */
class PersonIdGenerator
{
    public function next(Lab|int $lab, ?Carbon $date = null): string
    {
        $labId = $lab instanceof Lab ? $lab->id : $lab;
        $prefix = ($date ?? now())->format('dmy');

        $taken = Patient::withoutGlobalScopes()
            ->where('lab_id', $labId)
            ->where('person_id', 'like', $prefix.'%')
            ->pluck('person_id')
            ->map(fn (string $id) => substr($id, strlen($prefix)))
            ->filter(fn (string $suffix) => ctype_digit($suffix))
            ->map(fn (string $suffix) => (int) $suffix);

        $counter = ($taken->max() ?? 0) + 1;

        return $prefix.str_pad((string) $counter, 2, '0', STR_PAD_LEFT);
    }
}
