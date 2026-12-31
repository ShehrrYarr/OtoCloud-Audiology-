<?php

namespace App\Support;

use App\Diagnostics\Catalog;
use App\Models\AudiologySession;
use App\Models\Doctor;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who was seen, and when: every patient with a session, counted once however often they came.
 * Behind the monthly numbers on the dashboard and the patient list with its filters.
 */
final class PatientVisits
{
    /** Filter value for patients who came without a referring doctor. */
    public const NO_DOCTOR = 'none';

    public readonly ?string $from;

    public readonly ?string $to;

    /** @var list<string> */
    public readonly array $tests;

    /**
     * @param  string  $doctor  '' for all, NO_DOCTOR, or a doctor's id
     * @param  array<mixed>  $tests  any of these counts; empty for all
     * @param  ?string  $from  first day (Y-m-d); anything else is ignored
     */
    public function __construct(public readonly string $doctor = '', array $tests = [], ?string $from = null, ?string $to = null)
    {
        $this->tests = array_values(array_filter(array_keys(self::tests()), fn ($key) => in_array($key, $tests, true)));
        [$from, $to] = [self::day($from), self::day($to)];
        // Typed the wrong way round: take what was meant.
        [$this->from, $this->to] = $from && $to && $from > $to ? [$to, $from] : [$from, $to];
    }

    /** @return array<string, string> key => name, in the order of the Diagnostic Suite */
    public static function tests(): array
    {
        return ['aud' => 'PTA', 'imp' => 'Tympanometry', ...array_map(fn ($group) => $group['label'], Catalog::GROUPS)];
    }

    public static function day(?string $value): ?string
    {
        return $value && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /**
     * The last months up to this one, newest first.
     *
     * @return list<array{label: string, from: string, to: string, seen: int, new: int}>
     */
    public static function months(int $count = 12): array
    {
        $first = ClinicClock::now()->toImmutable()->startOfMonth()->subMonths($count - 1);
        $end = ClinicClock::now()->toImmutable()->endOfMonth();

        $seen = AudiologySession::query()->whereBetween('session_datetime', [$first, $end])
            ->selectRaw('substr(session_datetime, 1, 7) as month, count(distinct patient_id) as total')
            ->groupBy('month')->toBase()->pluck('total', 'month');
        $new = DB::query()
            ->fromSub(AudiologySession::query()->selectRaw('patient_id, min(session_datetime) as first_visit')->groupBy('patient_id')->toBase(), 'firsts')
            ->whereBetween('first_visit', [$first, $end])
            ->selectRaw('substr(first_visit, 1, 7) as month, count(*) as total')
            ->groupBy('month')->pluck('total', 'month');

        return collect(range($count - 1, 0))->map(function (int $i) use ($first, $seen, $new) {
            $month = $first->addMonths($i);

            return [
                'label' => $month->format('M Y'),
                'from' => $month->toDateString(),
                'to' => $month->endOfMonth()->toDateString(),
                'seen' => (int) ($seen[$month->format('Y-m')] ?? 0),
                'new' => (int) ($new[$month->format('Y-m')] ?? 0),
            ];
        })->all();
    }

    /** The visits that match every filter. */
    public function sessions(): Builder
    {
        return AudiologySession::query()
            ->when($this->from, fn ($q) => $q->where('session_datetime', '>=', $this->from.' 00:00:00'))
            ->when($this->to, fn ($q) => $q->where('session_datetime', '<=', $this->to.' 23:59:59'))
            ->when($this->tests, fn ($q) => $q->where(function ($q) {
                foreach ($this->tests as $test) {
                    $q->orWhere(fn ($q) => self::withTest($q, $test));
                }
            }))
            ->when($this->doctor !== '', fn ($q) => $q->whereHas('patient', fn ($q) => $this->doctor === self::NO_DOCTOR
                ? $q->whereNull('referring_doctor_id')
                : $q->where('referring_doctor_id', (int) $this->doctor)));
    }

    /** One row per patient, the latest visit first. Adds last_visit, visits and first_visit. */
    public function patients(): Builder
    {
        $visits = $this->sessions()->selectRaw('patient_id, max(session_datetime) as last_visit, count(*) as visits')->groupBy('patient_id');

        return Patient::query()
            ->joinSub($visits->toBase(), 'seen', 'seen.patient_id', '=', 'patients.id')
            ->select('patients.*', 'seen.last_visit', 'seen.visits')
            ->selectSub(AudiologySession::query()->selectRaw('min(session_datetime)')->whereColumn('audiology_sessions.patient_id', 'patients.id')->toBase(), 'first_visit')
            ->with('referringDoctor')
            ->orderByDesc('seen.last_visit')->orderByDesc('patients.id');
    }

    /** First visit ever was in the chosen dates. */
    public function isNew(Patient $patient): bool
    {
        $first = substr((string) $patient->first_visit, 0, 10);

        return (! $this->from || $first >= $this->from) && (! $this->to || $first <= $this->to);
    }

    /**
     * What was done at the matching visits of these patients.
     *
     * @return array<int, list<string>> patient id => names of tests
     */
    public function testsDone(Collection $patients): array
    {
        $done = [];
        foreach ($patients->pluck('id')->chunk(500) as $ids) {
            foreach (self::tests() as $key => $name) {
                $having = self::withTest($this->sessions()->whereIn('patient_id', $ids), $key)->distinct()->toBase()->pluck('patient_id');
                foreach ($having as $id) {
                    $done[$id][] = $name;
                }
            }
        }

        return $done;
    }

    /** @return Collection<int, object{id: ?int, name: string, total: int}> patients per referring doctor, most first */
    public function doctorTotals(): Collection
    {
        $totals = Patient::query()->whereIn('id', $this->sessions()->select('patient_id'))
            ->selectRaw('referring_doctor_id, count(*) as total')->groupBy('referring_doctor_id')->toBase()->get();
        $names = Doctor::query()->whereIn('id', $totals->pluck('referring_doctor_id')->filter())->pluck('name', 'id');

        return $totals->map(fn ($row) => (object) [
            'id' => $row->referring_doctor_id,
            'name' => $names[$row->referring_doctor_id] ?? 'Without a doctor',
            'total' => (int) $row->total,
        ])->sortBy([['total', 'desc'], ['name', 'asc']])->values();
    }

    /** @return array<string, int> test key => at how many visits it was done; only tests that were done */
    public function testTotals(): array
    {
        return array_filter(array_map(fn ($key) => self::withTest($this->sessions(), $key)->count(), array_combine(array_keys(self::tests()), array_keys(self::tests()))));
    }

    /** The chosen filters in words, for the printed list and the file. */
    public function summary(): string
    {
        $date = fn (string $day) => CarbonImmutable::parse($day)->format('d/m/Y');
        $parts = [match (true) {
            $this->from && $this->to => $date($this->from).' to '.$date($this->to),
            (bool) $this->from => 'From '.$date($this->from),
            (bool) $this->to => 'Until '.$date($this->to),
            default => 'All dates',
        }];
        if ($this->doctor !== '') {
            $parts[] = $this->doctor === self::NO_DOCTOR ? 'Without a referring doctor' : 'Referred by '.(Doctor::find((int) $this->doctor)?->name ?? 'unknown doctor');
        }
        if ($this->tests) {
            $parts[] = implode(' or ', array_map(fn ($key) => self::tests()[$key], $this->tests));
        }

        return implode(' · ', $parts);
    }

    private static function withTest(Builder $sessions, string $test): Builder
    {
        return match ($test) {
            'aud' => $sessions->whereHas('audiogramPoints'),
            'imp' => $sessions->where(fn ($q) => $q->whereHas('tympanometryRecords')->orWhereHas('acousticReflexes')),
            // ABR and OAE come from the Sentiero or are typed.
            'abr', 'oae' => $sessions->where(fn ($q) => $q
                ->whereHas('modules', fn ($q) => $q->whereIn('module_key', Catalog::GROUPS[$test]['modules']))
                ->orWhereHas('deviceTests', fn ($q) => $q->whereIn('type', $test === 'abr' ? ['abr', 'quick_abr'] : ['teoae']))),
            default => $sessions->whereHas('modules', fn ($q) => $q->whereIn('module_key', Catalog::GROUPS[$test]['modules'])),
        };
    }
}
