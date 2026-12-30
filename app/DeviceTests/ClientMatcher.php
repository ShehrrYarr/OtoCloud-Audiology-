<?php

namespace App\DeviceTests;

use App\Models\DeviceTest;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finds the client a device test belongs to. ID numbers typed on the device are not unique
 * (some are shared by several people), so a number alone never decides.
 */
class ClientMatcher
{
    /** The one client whose ID number, name and birth date are all the same, or null. */
    public function certain(DeviceTest $test): ?Patient
    {
        if (! $test->patient_number || ! $test->patient_birth_date || self::nameKey($test->patient_name) === '') {
            return null;
        }

        $matches = Patient::query()
            ->where(fn (Builder $q) => $this->whereNumber($q, $test->patient_number))
            ->whereDate('birth_date', $test->patient_birth_date)
            ->get()
            ->filter(fn (Patient $p) => self::nameKey($p->full_name) === self::nameKey($test->patient_name));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Clients that look like the person on the device, best first.
     *
     * @return Collection<int, array{patient: Patient, number: bool, name: bool, birth_date: bool}>
     */
    public function suggestions(DeviceTest $test, int $limit = 3): Collection
    {
        $words = array_filter(explode(' ', self::nameKey($test->patient_name)));
        $found = collect();

        if ($test->patient_number || $test->patient_birth_date) {
            $found = Patient::query()->where(function (Builder $q) use ($test) {
                if ($test->patient_number) {
                    $this->whereNumber($q, $test->patient_number);
                }
                if ($test->patient_birth_date) {
                    $q->orWhereDate('birth_date', $test->patient_birth_date);
                }
            })->limit(50)->get();
        }

        if ($words) {
            $named = Patient::query();
            foreach ($words as $word) {
                $named->where(fn (Builder $q) => $q->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%"));
            }
            $found = $found->concat($named->limit(50)->get());
        }

        return $found->unique('id')
            ->map(fn (Patient $p) => [
                'patient' => $p,
                'number' => $test->patient_number && in_array($test->patient_number, [$p->person_id, $p->cnic, ...$p->previousIds()], true),
                'name' => $words && self::nameKey($p->full_name) === self::nameKey($test->patient_name),
                'birth_date' => $test->patient_birth_date && $p->birth_date->isSameDay($test->patient_birth_date),
            ])
            // Sharing nothing but a birthday says little.
            ->filter(fn (array $s) => $s['number'] || $s['name'] || $this->shareWord($s['patient'], $words))
            ->sortByDesc(fn (array $s) => 3 * $s['number'] + 3 * $s['name'] + 2 * $s['birth_date'])
            ->take($limit)->values();
    }

    /** Lower-case words in alphabetical order: first and last name are sometimes typed the other way round. */
    public static function nameKey(?string $name): string
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($words);

        return implode(' ', $words);
    }

    private function shareWord(Patient $patient, array $words): bool
    {
        return array_intersect($words, explode(' ', self::nameKey($patient->full_name))) !== [];
    }

    private function whereNumber(Builder $query, string $number): void
    {
        $query->where('person_id', $number)->orWhere('previous_ids', 'like', '%,'.addcslashes($number, '%_\\').',%');
        if (preg_match('/^\d{13}$/', $number)) {
            $query->orWhere('cnic', $number);
        }
    }
}
