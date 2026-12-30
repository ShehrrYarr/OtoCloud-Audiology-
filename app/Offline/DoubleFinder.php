<?php

namespace App\Offline;

use App\DeviceTests\ClientMatcher;
use App\Models\Patient;
use App\Models\PossibleDouble;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Is a client who was registered on the laptop already known on the website?
 *
 * Families often use one CNIC and one mobile number for all their children, so neither
 * decides alone: name and birth date must agree too. Everything less certain is shown
 * to the clinic, which decides.
 */
class DoubleFinder
{
    /** The one client who is surely the same person, or null. */
    public function certain(int $labId, array $values): ?Patient
    {
        $same = $this->similar($labId, $values)->filter(function (Patient $p) use ($values) {
            $has = $p->getAttributes();
            $cnics = [$has['cnic'], $values['cnic'] ?? null];
            if (! $this->sameName($p, $values) || ! $this->sameBirth($p, $values) || $has['gender'] !== $values['gender']
                || (! in_array(null, $cnics, true) && $cnics[0] !== $cnics[1])) {
                return false;
            }

            return $this->equal($has['cnic'], $values['cnic'] ?? null) || $this->equal($has['mobile'], $values['mobile'] ?? null);
        });

        return $same->count() === 1 ? $same->first() : null;
    }

    /** Puts a new client next to the ones it may be the same as. */
    public function note(Patient $new): void
    {
        $values = $new->getAttributes();
        $this->similar($new->lab_id, $values)
            ->reject(fn (Patient $p) => $p->is($new))
            ->filter(function (Patient $p) use ($values) {
                $has = $p->getAttributes();
                $name = $this->sameName($p, $values);
                $birth = $this->sameBirth($p, $values);
                $cnic = $this->equal($has['cnic'], $values['cnic'] ?? null);
                $mobile = $this->equal($has['mobile'], $values['mobile'] ?? null);

                // Brothers and sisters share a CNIC or mobile, but have other names and birth dates.
                return ($name && ($birth || $cnic || $mobile)) || ($birth && ($cnic || $mobile));
            })
            ->each(fn (Patient $p) => PossibleDouble::note($p, $new));
    }

    /** @return Collection<int, Patient> */
    private function similar(int $labId, array $values): Collection
    {
        return Patient::withoutGlobalScopes()->where('lab_id', $labId)->where(function ($q) use ($values) {
            $q->whereDate('birth_date', Carbon::parse($values['birth_date'])->toDateString());
            foreach (['cnic', 'mobile'] as $column) {
                if ($values[$column] ?? null) {
                    $q->orWhere($column, $values[$column]);
                }
            }
        })->get();
    }

    private function sameName(Patient $p, array $values): bool
    {
        return ClientMatcher::nameKey($p->full_name) === ClientMatcher::nameKey($values['first_name'].' '.$values['last_name']);
    }

    private function sameBirth(Patient $p, array $values): bool
    {
        return $p->birth_date->isSameDay(Carbon::parse($values['birth_date']));
    }

    private function equal(?string $a, ?string $b): bool
    {
        return $a !== null && $a !== '' && $a === $b;
    }
}
