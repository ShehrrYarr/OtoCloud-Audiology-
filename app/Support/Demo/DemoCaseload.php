<?php

namespace App\Support\Demo;

use App\Enums\AppointmentStatus;
use App\Enums\JournalEntryType;
use App\Enums\ServiceType;
use App\Enums\SessionStatus;
use App\Models\AcousticReflex;
use App\Models\Appointment;
use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\DiagnosticModuleData;
use App\Models\Doctor;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\PatientJournal;
use App\Models\TympanometryRecord;
use App\Models\User;
use App\Services\PersonIdGenerator;
use App\Support\ClinicClock;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * The demo lab's recent caseload, on top of SampleClinicData's roster: more
 * clients, repeat visits and appointments, covering every kind of result.
 *
 * All people here are invented. Dates are relative to the day of the reset, so
 * the demo always looks like a clinic in use.
 *
 * A visit's thresholds: 'ac' at 250, 500, 1k, 2k, 4k, 8k Hz and 'bc' at 250,
 * 500, 1k, 2k, 4k Hz. null = not tested, '45m' = masked, '70nr' = no response.
 * 'tymp' is [ear canal volume ml, pressure daPa, compliance ml, gradient daPa].
 */
class DemoCaseload
{
    private const AC = [250, 500, 1000, 2000, 4000, 8000];

    private const BC = [250, 500, 1000, 2000, 4000];

    private const HF = [9000, 10000, 12500, 14000, 16000];

    public function __construct(
        private TenantContext $tenant,
        private PersonIdGenerator $personIds,
        private DemoDeviceTests $deviceTests,
    ) {}

    public function populate(Lab $lab): void
    {
        $this->tenant->run($lab->id, function () use ($lab) {
            $admin = $lab->admin;
            $doctors = Doctor::all()->keyBy('name');

            // The sample roster registered years ago: keep "Recently added clients" for the recent ones.
            foreach (Patient::all() as $patient) {
                $patient->forceFill(['created_at' => Carbon::createFromFormat('dmy', substr($patient->person_id, 0, 6))->setTime(9, 0)])->saveQuietly();
            }

            foreach (self::followUps() as $personId => $visits) {
                $patient = Patient::where('person_id', $personId)->firstOrFail();
                foreach ($visits as $visit) {
                    $this->addVisit($patient, $visit, $admin);
                }
            }

            foreach (self::clients() as $i => $client) {
                $first = $this->at($client['visits'][0], $i);
                $patient = Patient::create([
                    'person_id' => $this->personIds->next($lab, $first),
                    'first_name' => $client['name'][0],
                    'last_name' => $client['name'][1],
                    'initials' => $client['name'][0][0].$client['name'][1][0],
                    'gender' => $client['gender'],
                    'birth_date' => $first->copy()->subMonths($client['months'])->subDays(9)->toDateString(),
                    'mobile' => sprintf('0300-55501%02d', $i + 1),
                    'email' => $client['email'] ?? null,
                    'city' => $client['city'],
                    'country' => 'Pakistan',
                    'state' => 'Punjab',
                    'category_1' => $client['months'] < 216 ? 'Paediatric' : 'Adult',
                    'referring_doctor_id' => isset($client['doctor']) ? $doctors[SampleClinicData::DOCTORS[$client['doctor']]['name']]->id : null,
                ]);
                $patient->forceFill([
                    'created_at' => $first->copy()->subMinutes(25),
                    'referred_at' => $patient->referring_doctor_id ? $first : null,
                ])->saveQuietly();

                $this->journal($patient, $admin, JournalEntryType::Note, 'Client registered', $client['history'], $first->copy()->subMinutes(20));
                foreach ($client['visits'] as $visit) {
                    $this->addVisit($patient, $visit, $admin, $i, $client['history']);
                }
            }

            $this->addTrialEntry();
            $this->addAppointments();
        });
    }

    private function at(array $visit, int $slot = 0): Carbon
    {
        return ClinicClock::now()->subDays($visit['ago'])->setTime(9 + $slot % 7, ($slot * 20) % 60);
    }

    private function addVisit(Patient $patient, array $visit, ?User $admin, int $slot = 0, string $history = ''): void
    {
        $at = $this->at($visit, $slot);
        $text = array_filter([
            'history' => $history,
        ]);

        $session = AudiologySession::create([
            'patient_id' => $patient->id,
            'examiner_name' => 'ADM',
            'protocol_name' => 'Diagnostic Suite',
            'session_datetime' => $at,
            'comments' => $visit['comments'] ?? null,
            'diagnosis' => $visit['diagnosis'],
            'recommendations' => $visit['plan'],
            'report_json' => $text ? ['text' => array_map(fn (string $t) => ['text' => $t, 'auto' => ''], $text)] : null,
            'status' => ($visit['draft'] ?? false) ? SessionStatus::Draft : SessionStatus::Final,
        ]);

        $points = [];
        foreach (['right', 'left'] as $ear) {
            $points = [...$points,
                ...$this->points($ear, 'air', self::AC, $visit[$ear]['ac'] ?? []),
                ...$this->points($ear, 'bone', self::BC, $visit[$ear]['bc'] ?? []),
                ...$this->points($ear, 'air', self::HF, $visit[$ear]['hf'] ?? [], ['transducer' => 'hf_phone']),
                ...$this->points($ear, 'air', self::AC, $visit[$ear]['mcl'] ?? [], ['curve_type' => 'MCL']),
                ...$this->points($ear, 'air', self::AC, $visit[$ear]['ucl'] ?? [], ['curve_type' => 'UCL']),
                ...$this->points($ear, 'air', self::AC, $visit[$ear]['tinnitus'] ?? [], ['curve_type' => 'tinnitus']),
            ];
        }
        $this->insertPoints($session, $points);

        $probe = $visit['probe'] ?? 226;
        foreach ($visit['tymp'] ?? [] as $ear => [$volume, $pressure, $compliance, $gradient]) {
            TympanometryRecord::create([
                'audiology_session_id' => $session->id, 'patient_id' => $patient->id, 'probe_hz' => $probe, 'ear' => $ear,
                'volume_ml' => $volume, 'pressure_dapa' => $pressure, 'compliance_ml' => $compliance, 'gradient_dapa' => $gradient, 'recorded_at' => $at,
            ]);
        }

        // Reflex threshold at 500 Hz to 2 kHz (5 dB more at 4 kHz), or null for absent.
        foreach ($visit['reflexes'] ?? [] as $ear => $threshold) {
            foreach (AcousticReflex::FREQUENCIES as $frequency) {
                AcousticReflex::create([
                    'audiology_session_id' => $session->id, 'ear' => $ear, 'mode' => 'ipsi', 'frequency_hz' => $frequency,
                    'threshold_db' => $threshold === null ? null : $threshold + ($frequency === 4000 ? 5 : 0), 'absent' => $threshold === null,
                ]);
            }
        }

        $modules = $visit['modules'] ?? [];
        if (isset($visit['otoscopy'])) {
            $modules = ['otoscopy' => self::otoscopy(...$visit['otoscopy']), ...$modules];
        }
        foreach ($modules as $key => $payload) {
            DiagnosticModuleData::create(['audiology_session_id' => $session->id, 'module_key' => $key, 'payload_json' => $payload]);
        }

        // As if the OtoCloud Helper had sent them.
        foreach ($visit['sentiero'] ?? [] as $kind => $arguments) {
            $this->deviceTests->{$kind}($session, ...$arguments);
        }

        foreach ($visit['journal'] ?? [] as [$type, $title, $body]) {
            $this->journal($patient, $admin, $type, $title, $body, $at->copy()->addMinutes(40));
        }
    }

    private function points(string $ear, string $conduction, array $frequencies, array $levels, array $extra = []): array
    {
        $points = [];
        foreach ($levels as $i => $level) {
            if ($level !== null) {
                $points[] = [
                    'ear' => $ear, 'conduction' => $conduction, 'frequency_hz' => $frequencies[$i], 'db_hl' => (int) $level,
                    'transducer' => $conduction === 'bone' ? 'bone' : 'phone', 'curve_type' => 'HL',
                    'masked' => str_ends_with((string) $level, 'm'), 'no_response' => str_ends_with((string) $level, 'nr'), ...$extra,
                ];
            }
        }

        return $points;
    }

    /** One insert per session: the reset rebuilds about a thousand points. */
    private function insertPoints(AudiologySession $session, array $points): void
    {
        AudiogramPoint::insert(array_map(fn (array $p) => [
            ...$p, 'lab_id' => $session->lab_id, 'audiology_session_id' => $session->id, 'stimulus' => 'tone', 'created_at' => now(), 'updated_at' => now(),
        ], $points));
    }

    private function journal(Patient $patient, ?User $admin, JournalEntryType $type, string $title, string $body, Carbon $at): void
    {
        PatientJournal::create([
            'patient_id' => $patient->id, 'author_user_id' => $admin?->id, 'entry_type' => $type, 'title' => $title, 'body' => $body,
            'visible_to_patient' => $type === JournalEntryType::Counseling, 'recorded_at' => $at,
        ]);
    }

    /** A test entered on the live demo on 29 December 2026, kept as it was. */
    private function addTrialEntry(): void
    {
        $session = AudiologySession::create([
            'patient_id' => Patient::where('person_id', '20122601')->firstOrFail()->id, 'examiner_name' => 'DA', 'protocol_name' => 'Tymp 226',
            'session_datetime' => '2026-12-29 06:22:03', 'status' => SessionStatus::Draft,
        ]);
        $this->insertPoints($session, [
            ...$this->points('right', 'air', self::AC, [20, 20, 20, 15, 20, 15]),
            ...$this->points('left', 'air', self::AC, [10, 20, 20, 15]),
        ]);
        DiagnosticModuleData::create(['audiology_session_id' => $session->id, 'module_key' => 'tuning_fork', 'payload_json' => self::fork('central', 'positive', 'positive')]);
    }

    private function addAppointments(): void
    {
        $patients = Patient::all()->keyBy('full_name');
        $status = AppointmentStatus::class;
        $service = ServiceType::class;

        // [client, days from today, hour, minute, service, status, notes]
        $rows = [
            ['Zohaib Anwar', 0, 9, 30, $service::FullAudiometry, $status::Confirmed, 'Six-month check after middle-ear treatment.'],
            ['Ghulam Rasool', 0, 11, 0, $service::HearingAidFitting, $status::Confirmed, 'Fine tuning, both aids.'],
            ['Shazia Parveen', 0, 15, 30, $service::FullAudiometry, $status::Pending, 'Repeat bone conduction with masking.'],
            ['Inaya Rehman', 2, 9, 0, $service::HearingScreening, $status::Confirmed, 'Diagnostic ABR, natural sleep.'],
            ['Farhan Siddique', 3, 12, 0, $service::FullAudiometry, $status::Confirmed, null],
            ['Tanveer Abbas', 5, 10, 30, $service::FullAudiometry, $status::Pending, 'Annual noise monitoring.'],
            ['Hassan Raza', 6, 14, 0, $service::Consultation, $status::Confirmed, 'Cochlear implant counselling with the family.'],
            ['Rukhsana Bibi', 8, 11, 30, $service::Tympanometry, $status::Pending, null],
            ['Naveed Akram', 9, 16, 0, $service::HearingAidFitting, $status::Pending, 'Trial of open-fit aids.'],
            ['Nasreen Akhtar', 13, 10, 0, $service::Consultation, $status::Confirmed, 'Discuss ENT opinion.'],
            ['Usman Ghani', -4, 10, 0, $service::HearingScreening, $status::Completed, null],
            ['Saima Riaz', -11, 15, 40, $service::FullAudiometry, $status::Completed, null],
            ['Allah Ditta', -16, 9, 30, $service::HearingAidFitting, $status::Cancelled, 'Asked to rebook after Eid.'],
            ['Rabia Aslam', -21, 13, 0, $service::FullAudiometry, $status::Completed, null],
        ];

        foreach ($rows as [$name, $days, $hour, $minute, $type, $state, $notes]) {
            Appointment::create([
                'patient_id' => $patients[$name]->id, 'service_type' => $type, 'status' => $state, 'notes' => $notes,
                'scheduled_at' => ClinicClock::now()->addDays($days)->setTime($hour, $minute),
            ]);
        }

        $today = collect($rows)->where(1, 0)->map(fn ($r) => $patients[$r[0]]->id)->all();
        Patient::query()->update(['with_schedule_today' => false]);
        Patient::whereKey($today)->update(['with_schedule_today' => true]);
    }

    private static function fork(string $weber, string $right, string $left): array
    {
        return ['frequency' => 512, 'weber' => $weber, 'results' => ['right' => ['rinne' => $right], 'left' => ['rinne' => $left]]];
    }

    /** Speech table; per ear [SRT, word recognition %, at level]. */
    private static function speech(array $right, array $left): array
    {
        $row = fn (array $e) => ['srt' => $e[0], 'wrs' => $e[1], 'wrs_level' => $e[2]];

        return ['material' => 'Urdu bisyllabic words', 'presentation' => 'mlv', 'transducer' => 'phones', 'results' => ['right' => $row($right), 'left' => $row($left)]];
    }

    /** TEOAE; per ear [result, SNR in dB at 1, 1.5, 2, 3 and 4 kHz, reproducibility %]. */
    private static function teoae(array $right, array $left): array
    {
        $bands = fn (array $snr) => collect([1000, 1500, 2000, 3000, 4000])->mapWithKeys(fn (int $f, int $i) => [$f => ['oae' => $snr[$i] - 8, 'noise' => -8]])->all();
        $summary = fn (array $e) => ['result' => $e[0], 'reproducibility' => $e[2], 'stability' => 96];

        return ['stimulus' => 'nonlinear', 'level' => 85, 'snr_criterion' => 6,
            'bands' => ['right' => $bands($right[1]), 'left' => $bands($left[1])],
            'summary' => ['right' => $summary($right), 'left' => $summary($left)]];
    }

    private static function abr(string $right, string $left): array
    {
        return ['protocol' => 'Chirp, 35 dB nHL', 'state' => 'asleep', 'results' => [
            'right' => ['result' => $right, 'level' => 35, 'time' => $right === 'pass' ? 72 : 180, 'artifacts' => 5],
            'left' => ['result' => $left, 'level' => 35, 'time' => $left === 'pass' ? 68 : 180, 'artifacts' => 6],
        ]];
    }

    /** Each ear: findings (Catalog::OTOSCOPY), and own words as a last item starting with '+'. */
    private static function otoscopy(array $right, array $left): array
    {
        $payload = [];
        foreach (['right' => $right, 'left' => $left] as $ear => $items) {
            $payload["{$ear}_findings"] = array_values(array_filter($items, fn ($i) => $i[0] !== '+'));
            if ($items !== [] && end($items)[0] === '+') {
                $payload["{$ear}_notes"] = substr(end($items), 1);
            }
        }

        return $payload;
    }

    /** Recent visits of the sample roster, by Person ID. */
    private static function followUps(): array
    {
        $counselled = [JournalEntryType::Counseling, 'Results explained', 'Compared with the last audiogram and explained to the client/family.'];

        return [
            '04121701' => [ // Aswad Fatima: treated, back to normal
                ['ago' => 240, 'right' => ['ac' => [25, 25, 25, 20, 20, 25], 'bc' => [10, 10, 10, 10, 10]], 'left' => ['ac' => [25, 30, 25, 20, 25, 25], 'bc' => [10, 10, 10, 15, 10]],
                    'tymp' => ['right' => [0.8, -90, 0.4, 100], 'left' => [0.8, -140, 0.4, 120]], 'reflexes' => ['right' => 100, 'left' => null],
                    'otoscopy' => [['clear_canal', '+slightly dull T.M'], ['clear_canal', 'dull_tm']], 'diagnosis' => 'Improving middle-ear function, both ears.', 'plan' => "Continue ENT follow-up\nRe-test in 6 months"],
                ['ago' => 35, 'right' => ['ac' => [10, 10, 10, 5, 10, 15], 'bc' => [5, 5, 5, 5, 5]], 'left' => ['ac' => [15, 10, 10, 10, 10, 10], 'bc' => [5, 5, 5, 5, 10]],
                    'tymp' => ['right' => [0.9, -20, 0.6, 85], 'left' => [0.9, -35, 0.5, 90]], 'reflexes' => ['right' => 85, 'left' => 85],
                    'otoscopy' => [['clear_canal', 'intact_tm'], ['clear_canal', 'intact_tm']], 'diagnosis' => 'Hearing within normal limits, both ears.', 'plan' => "No further treatment needed\nReview in 1 year, or sooner if colds return",
                    'modules' => ['tuning_fork' => self::fork('central', 'positive', 'positive'), 'speech_table' => self::speech([10, 100, 50], [10, 100, 50]),
                        'teoae' => self::teoae(['pass', [9, 12, 14, 11, 8], 92], ['pass', [8, 11, 12, 10, 7], 90])],
                    'journal' => [$counselled]],
            ],
            '14021802' => [ // Fazal Kareem: slow progression, now fitted
                ['ago' => 300, 'right' => ['ac' => [25, 30, 35, 50, 65, 75], 'bc' => [20, 25, 35, 45, 60]], 'left' => ['ac' => [25, 30, 35, 55, 70, 80], 'bc' => [20, 25, 30, 50, 65]],
                    'tymp' => ['right' => [1.3, -15, 0.9, 90], 'left' => [1.3, -20, 0.8, 95]], 'reflexes' => ['right' => 95, 'left' => 95],
                    'diagnosis' => 'Bilateral sloping sensorineural hearing loss, slightly worse than the last test.', 'plan' => 'Hearing aids recommended, both ears',
                    'modules' => ['speech_table' => self::speech([40, 84, 75], [45, 80, 80])], 'journal' => [$counselled]],
                ['ago' => 60, 'right' => ['ac' => [25, 30, 40, 55, 65, 80], 'bc' => [20, 25, 35, 50, 60]], 'left' => ['ac' => [30, 30, 40, 55, 70, 85], 'bc' => [20, 25, 35, 50, 65]],
                    'diagnosis' => 'Stable sensorineural hearing loss. Good aided benefit.', 'plan' => "Continue with both hearing aids\nReview in 6 months",
                    'journal' => [[JournalEntryType::FollowUp, 'Hearing aid review', 'Wears both aids about 8 hours a day. Television volume is down. New domes fitted.']]],
            ],
            '16021801' => [ // Muhammad Ali: noise monitoring
                ['ago' => 330, 'right' => ['ac' => [15, 15, 15, 20, 60, 30], 'bc' => [10, 10, 15, 20, 55]], 'left' => ['ac' => [10, 15, 20, 25, 65, 35], 'bc' => [10, 10, 15, 20, 60]],
                    'diagnosis' => 'Bilateral 4 kHz notch, 5 dB worse than the last test.', 'plan' => "Custom ear plugs\nAnnual monitoring", 'journal' => [$counselled]],
                ['ago' => 18, 'right' => ['ac' => [15, 15, 15, 25, 60, 35], 'bc' => [10, 10, 15, 20, 55]], 'left' => ['ac' => [15, 15, 20, 30, 65, 40], 'bc' => [10, 10, 15, 25, 60]],
                    'tymp' => ['right' => [1.2, 0, 1.0, 75], 'left' => [1.2, -5, 0.9, 80]],
                    'diagnosis' => 'Bilateral noise-type notch, stable over one year.', 'plan' => "Continue hearing protection\nNext test in 1 year"],
            ],
            '19021802' => [ // Muhammad Imran
                ['ago' => 90, 'right' => ['ac' => [45, 45, 55, 60, 65, 70], 'bc' => [40, 40, 50, 55, 60]], 'left' => ['ac' => [40, 45, 50, 55, 60, 65], 'bc' => [35, 40, 45, 50, 55]],
                    'tymp' => ['right' => [1.0, -30, 0.6, 105], 'left' => [1.0, -30, 0.6, 105]], 'reflexes' => ['right' => 100, 'left' => 100],
                    'diagnosis' => 'Bilateral moderate sensorineural hearing loss.', 'plan' => 'Hearing aid trial, both ears',
                    'modules' => ['speech_table' => self::speech([55, 76, 85], [50, 80, 80])]],
            ],
        ];
    }

    private static function clients(): array
    {
        $counselling = JournalEntryType::Counseling;
        $followUp = JournalEntryType::FollowUp;
        $referral = JournalEntryType::Referral;
        $clear = [['clear_canal', 'intact_tm'], ['clear_canal', 'intact_tm']];
        $normalTymps = ['right' => [1.1, -10, 0.8, 80], 'left' => [1.1, -5, 0.7, 85]];

        return [
            // Newborn screening, pass
            ['name' => ['Hamdan', 'Yousaf'], 'gender' => 'male', 'months' => 1, 'city' => 'Bahawalpur', 'doctor' => 'sadia', 'history' => 'Newborn hearing screening. Full-term birth. No family H/O hearing loss.',
                'visits' => [['ago' => 6, 'otoscopy' => $clear, 'diagnosis' => 'Passed newborn hearing screening, both ears.', 'plan' => 'No further test needed unless the family has concerns',
                    'sentiero' => ['teoae' => [['right' => true, 'left' => true]], 'quickAbr' => [['right' => true, 'left' => true]]],
                    'journal' => [[$counselling, 'Results explained', 'Parents given the hearing and speech milestones sheet.']]]]],

            // Newborn screening, refer, then re-test
            ['name' => ['Inaya', 'Rehman'], 'gender' => 'female', 'months' => 2, 'city' => 'Yazman', 'doctor' => 'sadia', 'history' => 'Referred after hospital screening. Born at 34 weeks, 9 days in the nursery with jaundice.',
                'visits' => [
                    ['ago' => 47, 'otoscopy' => $clear, 'diagnosis' => 'Referred on screening, both ears.', 'plan' => 'Repeat screening in 4 weeks',
                        'modules' => ['teoae' => self::teoae(['refer', [1, 2, 4, 3, 2], 31], ['refer', [2, 4, 5, 3, 1], 42]), 'abris' => self::abr('refer', 'refer')]],
                    ['ago' => 13, 'otoscopy' => $clear, 'probe' => 1000, 'tymp' => ['right' => [0.6, -10, 0.9, null], 'left' => [0.6, 0, 1.0, null]],
                        'diagnosis' => 'Left ear passed. Right ear referred again.', 'plan' => "Diagnostic ABR, right ear\nPaediatric review",
                        'modules' => ['teoae' => self::teoae(['refer', [0, 2, 3, 2, 1], 28], ['pass', [7, 9, 12, 10, 8], 86]), 'abris' => self::abr('refer', 'pass')],
                        'journal' => [[$referral, 'Referred for diagnostic ABR', 'Right ear did not pass twice. Appointment booked, family informed.']]],
                    ['ago' => 4, 'otoscopy' => $clear, 'diagnosis' => 'Moderate hearing loss likely in the right ear. Left ear within normal limits.', 'plan' => "Repeat ABR with bone conduction in 4 weeks\nPlan a hearing aid for the right ear",
                        'sentiero' => [
                            'abr' => [[
                                'right' => [[80, 7.3, 'all'], [70, 7.7, 'all'], [60, 8.2, 'V'], [50, 8.9, 'suggested'], [40, null, 'V']],
                                'left' => [[70, 6.9, 'all'], [50, 7.4, 'all'], [40, 7.9, 'V'], [30, 8.4, 'V'], [20, 9.3, 'suggested']],
                            ], ['right' => ['traces' => [3 => ['status' => 'doubtful'], 4 => ['status' => 'none']]]]],
                            'teoae' => [['right' => false, 'left' => true]],
                        ],
                        'journal' => [[$counselling, 'ABR explained', 'Shown to the parents: the curves of both ears, and what the quieter levels mean for speech.']]],
                ]],

            // Glue ear, treated: conductive to normal over three visits
            ['name' => ['Zohaib', 'Anwar'], 'gender' => 'male', 'months' => 76, 'city' => 'Bahawalpur', 'doctor' => 'raza', 'history' => 'Teacher reports poor attention. Snoring and frequent colds. Sits close to the television.',
                'visits' => [
                    ['ago' => 205, 'right' => ['ac' => [45, 45, 40, 35, 40, 45], 'bc' => [10, 10, 10, 10, 15]], 'left' => ['ac' => [45, 50, 45, 40, 45, 45], 'bc' => [10, 10, 10, 15, 15]],
                        'tymp' => ['right' => [0.8, null, 0.1, null], 'left' => [0.7, null, 0.1, null]], 'reflexes' => ['right' => null, 'left' => null], 'otoscopy' => [['dull_tm', 'effusion'], ['dull_tm', '+no light reflex']],
                        'diagnosis' => 'Bilateral conductive hearing loss with otitis media with effusion.', 'plan' => "ENT referral\nSit at the front of the class\nRe-test in 3 months",
                        'modules' => ['tuning_fork' => self::fork('central', 'negative', 'negative')],
                        'journal' => [[$referral, 'Referred to ENT', 'Letter given for middle-ear effusion, both ears.']]],
                    ['ago' => 112, 'right' => ['ac' => [30, 25, 25, 20, 25, 30], 'bc' => [10, 10, 10, 10, 10]], 'left' => ['ac' => [30, 30, 25, 25, 25, 30], 'bc' => [10, 10, 10, 10, 15]],
                        'tymp' => ['right' => [0.8, -180, 0.4, 130], 'left' => [0.8, -210, 0.25, 150]], 'otoscopy' => [['clear_canal', 'retraction'], ['clear_canal', 'retraction']],
                        'diagnosis' => 'Mild conductive loss, improving on treatment.', 'plan' => 'Continue treatment, re-test in 3 months', 'journal' => [[$followUp, 'Improving', 'Mother reports he answers from the next room now.']]],
                    ['ago' => 20, 'right' => ['ac' => [10, 10, 5, 5, 10, 10], 'bc' => [5, 5, 5, 5, 5]], 'left' => ['ac' => [15, 10, 10, 5, 10, 10], 'bc' => [5, 5, 5, 5, 5]],
                        'tymp' => ['right' => [0.8, -30, 0.5, 85], 'left' => [0.8, -40, 0.5, 90]], 'reflexes' => ['right' => 85, 'left' => 90], 'otoscopy' => $clear,
                        'diagnosis' => 'Hearing within normal limits, both ears.', 'plan' => 'Six-month check', 'modules' => ['tuning_fork' => self::fork('central', 'positive', 'positive')]],
                ]],

            // Perforation, one ear
            ['name' => ['Rukhsana', 'Bibi'], 'gender' => 'female', 'months' => 506, 'city' => 'Hasilpur', 'doctor' => 'tariq', 'history' => 'Right ear discharge on and off for 5 years, now dry. Reduced hearing on the right.',
                'visits' => [['ago' => 27, 'right' => ['ac' => [55, 50, 45, 35, 40, 45], 'bc' => ['10m', '10m', '10m', '15m', '15m']], 'left' => ['ac' => [15, 10, 10, 10, 15, 20], 'bc' => [10, 5, 5, 10, 10]],
                    'tymp' => ['right' => [3.9, null, 0.1, null], 'left' => [1.2, -15, 0.7, 85]], 'reflexes' => ['right' => null, 'left' => 90], 'otoscopy' => [['clear_canal', 'perforation', '+dry, central'], ['clear_canal', 'intact_tm']],
                    'diagnosis' => 'Right conductive hearing loss with tympanic membrane perforation.', 'plan' => "ENT opinion on repair\nKeep the right ear dry",
                    'modules' => ['tuning_fork' => self::fork('right', 'negative', 'positive')],
                    'journal' => [[$counselling, 'Ear care', 'Shown how to keep water out of the right ear while bathing.']]]]],

            // Eustachian tube dysfunction, thresholds normal
            ['name' => ['Bilal', 'Hussain'], 'gender' => 'male', 'months' => 211, 'city' => 'Bahawalpur', 'doctor' => 'imran', 'history' => 'Blocked feeling in both ears after a flight 3 weeks ago. Seasonal allergy.',
                'visits' => [['ago' => 41, 'right' => ['ac' => [20, 20, 15, 10, 10, 15], 'bc' => [15, 10, 10, 10, 10]], 'left' => ['ac' => [20, 20, 20, 15, 10, 15], 'bc' => [15, 15, 15, 10, 10]],
                    'tymp' => ['right' => [1.1, -190, 0.6, 120], 'left' => [1.0, -230, 0.25, 160]], 'otoscopy' => [['clear_canal', '+slightly retracted T.M'], ['clear_canal', 'retraction']],
                    'diagnosis' => 'Eustachian tube dysfunction, both ears. Hearing within normal limits.', 'plan' => "Medical management of allergy\nRepeat tympanometry in 6 weeks"]]],

            // Otosclerosis picture: mixed loss, stiff middle ear
            ['name' => ['Nasreen', 'Akhtar'], 'gender' => 'female', 'months' => 428, 'city' => 'Bahawalnagar', 'doctor' => 'raza', 'history' => 'Slowly worsening hearing in both ears since her second pregnancy. Mother had a similar loss.',
                'visits' => [['ago' => 34, 'right' => ['ac' => [60, 60, 55, 50, 50, 55], 'bc' => ['20m', '25m', '25m', '35m', '25m']], 'left' => ['ac' => [55, 55, 50, 50, 45, 50], 'bc' => ['20m', '20m', '25m', '35m', '20m']],
                    'tymp' => ['right' => [1.1, -10, 0.25, 95], 'left' => [1.1, -5, 0.28, 95]], 'reflexes' => ['right' => null, 'left' => null], 'otoscopy' => $clear,
                    'diagnosis' => 'Bilateral mixed hearing loss with bone conduction notch at 2 kHz and absent reflexes. Otosclerosis to be ruled out.', 'plan' => "ENT opinion\nDiscuss hearing aids and surgery",
                    'modules' => ['tuning_fork' => self::fork('central', 'negative', 'negative'), 'speech_table' => self::speech([55, 96, 90], [50, 96, 85])],
                    'journal' => [[$referral, 'Referred back to ENT', 'Report sent with both audiogram and tympanogram.']]]]],

            // Ossicular chain after injury
            ['name' => ['Kashif', 'Mahmood'], 'gender' => 'male', 'months' => 352, 'city' => 'Lodhran', 'doctor' => 'tariq', 'history' => 'Reduced hearing in the right ear since a motorcycle accident 2 months ago.',
                'visits' => [['ago' => 55, 'right' => ['ac' => [60, 60, 55, 50, 55, 60], 'bc' => ['10m', '10m', '10m', '15m', '15m']], 'left' => ['ac' => [10, 10, 10, 10, 15, 15], 'bc' => [5, 5, 10, 10, 10]],
                    'tymp' => ['right' => [1.3, 5, 2.6, 40], 'left' => [1.2, 0, 0.9, 80]], 'reflexes' => ['right' => null, 'left' => 85], 'otoscopy' => $clear,
                    'diagnosis' => 'Right conductive hearing loss with a highly mobile middle ear. Ossicular discontinuity suspected.', 'plan' => 'ENT referral with CT of the temporal bone',
                    'modules' => ['tuning_fork' => self::fork('right', 'negative', 'positive')]]]],

            // Hearing aid user: REM and HIT
            ['name' => ['Ghulam', 'Rasool'], 'gender' => 'male', 'months' => 853, 'city' => 'Bahawalpur', 'doctor' => 'raza', 'history' => 'Gradual loss over 10 years. Difficulty in the mosque and in family gatherings. Diabetic.',
                'visits' => [
                    ['ago' => 160, 'right' => ['ac' => [40, 45, 55, 65, 75, 85], 'bc' => [35, 40, 50, 60, 70]], 'left' => ['ac' => [40, 45, 50, 65, 75, 90], 'bc' => [35, 40, 50, 60, 70]],
                        'tymp' => ['right' => [1.4, -20, 0.9, 90], 'left' => [1.4, -15, 0.8, 90]], 'reflexes' => ['right' => 100, 'left' => 100], 'otoscopy' => $clear,
                        'diagnosis' => 'Bilateral sloping sensorineural hearing loss.', 'plan' => "Hearing aids, both ears\nImpressions taken today",
                        'modules' => ['speech_table' => self::speech([55, 72, 90], [50, 76, 85])], 'journal' => [[$counselling, 'Hearing aids discussed', 'Behind-the-ear aids chosen. Expectations and wearing schedule explained.']]],
                    ['ago' => 132, 'diagnosis' => 'Hearing aids fitted, both ears.', 'plan' => 'Review in 4 weeks',
                        'modules' => [
                            'rem' => ['rationale' => 'nal_nl2', 'signal' => 'ists', 'right_device' => 'Demo BTE 312', 'left_device' => 'Demo BTE 312', 'curves' => [
                                'right' => ['target_65' => [250 => 58, 500 => 64, 1000 => 70, 2000 => 78, 4000 => 80], 'rear_65' => [250 => 57, 500 => 63, 1000 => 71, 2000 => 76, 4000 => 76]],
                                'left' => ['target_65' => [250 => 58, 500 => 64, 1000 => 69, 2000 => 78, 4000 => 80], 'rear_65' => [250 => 58, 500 => 65, 1000 => 69, 2000 => 77, 4000 => 77]],
                            ]],
                            'hit' => ['standard' => 'iec_60118_7', 'coupler' => 'ha2', 'right_device' => 'Demo BTE 312', 'left_device' => 'Demo BTE 312', 'specs' => [
                                'ospl90_max' => ['right' => 124, 'left' => 124], 'fog_max' => ['right' => 58, 'left' => 57], 'range_low' => ['right' => 200, 'left' => 200], 'range_high' => ['right' => 6200, 'left' => 6100],
                                'ein' => ['right' => 19, 'left' => 20], 'thd_500' => ['right' => 0.9, 'left' => 1.1], 'thd_800' => ['right' => 0.7, 'left' => 0.8], 'battery' => ['right' => 1.2, 'left' => 1.2],
                            ]],
                        ]],
                    ['ago' => 40, 'right' => ['ac' => [40, 45, 55, 65, 75, 85], 'bc' => [35, 40, 50, 60, 70]], 'left' => ['ac' => [40, 45, 55, 65, 75, 90], 'bc' => [35, 40, 50, 60, 70]],
                        'diagnosis' => 'Thresholds stable. Good benefit from both aids.', 'plan' => 'Fine tuning for speech in noise', 'journal' => [[$followUp, 'Hearing aid review', 'Hears well at home. Still struggles in groups; noise programme added.']]],
                ]],

            // Severe loss in a child
            ['name' => ['Zainab', 'Noor'], 'gender' => 'female', 'months' => 101, 'city' => 'Ahmadpur East', 'doctor' => 'sadia', 'history' => 'Speech delay noticed at 2 years. Parents are cousins; an uncle is deaf. Wears hearing aids since age 4.',
                'visits' => [['ago' => 72, 'right' => ['ac' => [70, 75, 80, 85, 90, 95], 'bc' => ['40nr', 65, '70nr', '70nr', '70nr']], 'left' => ['ac' => [70, 75, 85, 85, 90, 90], 'bc' => ['40nr', 65, '70nr', '70nr', '70nr']],
                    'tymp' => ['right' => [0.9, -20, 0.5, 90], 'left' => [0.9, -15, 0.5, 85]], 'reflexes' => ['right' => null, 'left' => null], 'otoscopy' => $clear, 'comments' => 'Play audiometry, good cooperation.',
                    'diagnosis' => 'Bilateral severe sensorineural hearing loss.', 'plan' => "Continue hearing aids\nSpeech therapy twice a week\nReview in 6 months",
                    'journal' => [[$counselling, 'School support', 'Letter for the school: front seat, face the child when speaking.']]]]],

            // Cochlear implant candidate
            ['name' => ['Hassan', 'Raza'], 'gender' => 'male', 'months' => 55, 'city' => 'Bahawalpur', 'doctor' => 'sadia', 'history' => 'No response to sound since birth. No speech. Meningitis at 5 months.',
                'visits' => [['ago' => 24, 'right' => ['ac' => [90, 100, 110, '115nr', '115nr', null], 'bc' => [null, '60nr', '70nr', '70nr', '70nr']], 'left' => ['ac' => [95, 105, 110, '115nr', '115nr', null], 'bc' => [null, '60nr', '70nr', '70nr', '70nr']],
                    'tymp' => ['right' => [0.8, -25, 0.4, 95], 'left' => [0.8, -20, 0.4, 95]], 'otoscopy' => $clear, 'diagnosis' => 'Bilateral profound hearing loss.', 'plan' => "Refer for cochlear implant assessment\nMRI and CT of the inner ears",
                    'sentiero' => ['abr' => [['right' => [[95, null, 'V'], [80, null, 'V']], 'left' => [[95, null, 'V'], [80, null, 'V']]],
                        array_fill_keys(['right', 'left'], ['traces' => [['status' => 'none'], ['status' => 'none']]])], 'teoae' => [['right' => false, 'left' => false]]],
                    'journal' => [[$referral, 'Cochlear implant assessment', 'Family wants to go ahead. Referral letter and all reports handed over.']]]]],

            // Sudden loss, left ear, recovering
            ['name' => ['Farhan', 'Siddique'], 'gender' => 'male', 'months' => 461, 'city' => 'Bahawalpur', 'doctor' => 'nadia', 'history' => 'Woke up 2 days ago with no hearing in the left ear, with ringing and slight dizziness.',
                'visits' => [
                    ['ago' => 88, 'right' => ['ac' => [10, 10, 10, 15, 15, 20], 'bc' => [5, 10, 10, 10, 15]], 'left' => ['ac' => ['75m', '80m', '80m', '75m', '80m', '85m'], 'bc' => [null, '75m', '75m', '70m', '75m']],
                        'tymp' => $normalTymps, 'otoscopy' => $clear, 'diagnosis' => 'Sudden left sensorineural hearing loss.', 'plan' => 'Urgent ENT referral, same day', 'modules' => ['tuning_fork' => self::fork('right', 'positive', 'false_negative')],
                        'journal' => [[$referral, 'Urgent ENT referral', 'Seen the same day. Steroid treatment started.']]],
                    ['ago' => 74, 'right' => ['ac' => [10, 10, 10, 15, 15, 20], 'bc' => [5, 10, 10, 10, 15]], 'left' => ['ac' => ['50m', '55m', '55m', '50m', '60m', '70m'], 'bc' => ['45m', '50m', '50m', '45m', '55m']],
                        'diagnosis' => 'Left sensorineural hearing loss, recovering.', 'plan' => 'Complete the treatment, re-test in 6 weeks'],
                    ['ago' => 28, 'right' => ['ac' => [10, 10, 10, 15, 15, 20], 'bc' => [5, 10, 10, 10, 15]], 'left' => ['ac' => [25, 25, 25, '30m', '40m', '55m'], 'bc' => ['20m', '20m', '25m', '25m', '35m']],
                        'diagnosis' => 'Mild left loss remains, mostly at high frequencies.', 'plan' => "Repeat in 1 month\nMRI if it changes", 'modules' => ['sisi' => ['results' => ['left' => [2000 => ['level' => 50, 'heard' => 12], 4000 => ['level' => 60, 'heard' => 15]]]]],
                        'journal' => [[$followUp, 'Good recovery', 'Uses the phone on the left ear again. Ringing is much softer.']]],
                ]],

            // Low-frequency loss that comes and goes
            ['name' => ['Samina', 'Yasmeen'], 'gender' => 'female', 'months' => 570, 'city' => 'Bahawalpur', 'doctor' => 'nadia', 'history' => 'Attacks of spinning for 2 to 3 hours with fullness and roaring in the right ear.',
                'visits' => [
                    ['ago' => 118, 'right' => ['ac' => [55, 50, 40, 25, 25, 30], 'bc' => ['45m', '45m', '35m', '20m', '20m']], 'left' => ['ac' => [15, 15, 10, 15, 20, 20], 'bc' => [10, 10, 10, 10, 15]],
                        'tymp' => $normalTymps, 'otoscopy' => $clear, 'diagnosis' => 'Right low-frequency sensorineural hearing loss.', 'plan' => "Neurology and ENT review\nLow-salt diet"],
                    ['ago' => 30, 'right' => ['ac' => [35, 30, 25, 20, 20, 25], 'bc' => ['30m', '25m', '20m', '15m', '15m']], 'left' => ['ac' => [15, 15, 10, 15, 20, 20], 'bc' => [10, 10, 10, 10, 15]],
                        'diagnosis' => 'Right loss has improved between attacks.', 'plan' => 'Test again during the next attack if possible', 'modules' => ['mld' => ['stimulus' => 'tone', 'frequency' => 500, 'noise_level' => 60, 'so_no' => 52, 'spi_no' => 41]]],
                ]],

            // Factory worker, yearly monitoring
            ['name' => ['Tanveer', 'Abbas'], 'gender' => 'male', 'months' => 540, 'city' => 'Hasilpur', 'history' => 'Works in a cotton ginning factory for 15 years. Uses ear plugs only sometimes.',
                'visits' => [
                    ['ago' => 730, 'right' => ['ac' => [10, 10, 15, 20, 40, 30], 'bc' => [10, 10, 10, 20, 35]], 'left' => ['ac' => [10, 15, 15, 20, 45, 30], 'bc' => [10, 10, 15, 20, 40]], 'diagnosis' => 'Early noise-type notch at 4 kHz.', 'plan' => 'Ear muffs at work, yearly test'],
                    ['ago' => 365, 'right' => ['ac' => [15, 15, 15, 25, 50, 35], 'bc' => [10, 10, 15, 20, 45]], 'left' => ['ac' => [15, 15, 20, 30, 55, 40], 'bc' => [10, 10, 15, 25, 50]], 'diagnosis' => 'Notch at 4 kHz is deeper than last year.', 'plan' => 'Move to a quieter section, yearly test'],
                    ['ago' => 3, 'draft' => true, 'right' => ['ac' => [15, 20, 20, 35, 60, 45], 'bc' => [10, 15, 20, 30, 55]], 'left' => ['ac' => [15, 20, 25, 40, 65, 50], 'bc' => [15, 15, 20, 35, 60]],
                        'tymp' => $normalTymps, 'otoscopy' => $clear, 'diagnosis' => 'Progressing noise-type hearing loss, both ears.', 'plan' => "Report to the factory doctor\nHearing protection fitted today"],
                ]],

            // Chronic ear disease on top of age-related loss
            ['name' => ['Allah', 'Ditta'], 'gender' => 'male', 'months' => 760, 'city' => 'Khairpur Tamewali', 'doctor' => 'tariq', 'history' => 'Discharge from both ears since childhood. Hearing worse in the last 3 years.',
                'visits' => [['ago' => 65, 'right' => ['ac' => [75, 75, 70, 75, 85, 95], 'bc' => ['30m', '40m', '45m', '55m', '60m']], 'left' => ['ac' => [70, 70, 75, 75, 85, 90], 'bc' => ['30m', '35m', '45m', '55m', '60m']],
                    'tymp' => ['right' => [4.2, null, 0.1, null], 'left' => [3.6, null, 0.1, null]], 'otoscopy' => [['perforation', '+large, moist'], ['perforation', 'scarring', '+subtotal, dry']],
                    'diagnosis' => 'Bilateral severe mixed hearing loss with perforations.', 'plan' => "ENT treatment first\nThen hearing aids with vented moulds",
                    'modules' => ['tuning_fork' => self::fork('central', 'negative', 'negative'), 'speech_table' => self::speech([75, 68, 105], [70, 72, 100])]]]],

            // Tinnitus, normal hearing
            ['name' => ['Mehwish', 'Iqbal'], 'gender' => 'female', 'months' => 317, 'city' => 'Bahawalpur', 'doctor' => 'imran', 'email' => 'mehwish.iqbal@example.pk', 'history' => 'High-pitched ringing in both ears for 4 months, worse at night.',
                'visits' => [['ago' => 16, 'right' => ['ac' => [10, 5, 5, 10, 10, 15], 'bc' => [5, 5, 5, 5, 10], 'tinnitus' => [null, null, null, null, null, 20]], 'left' => ['ac' => [10, 10, 5, 5, 15, 15], 'bc' => [5, 5, 5, 5, 10], 'tinnitus' => [null, null, null, null, null, 25]],
                    'tymp' => $normalTymps, 'reflexes' => ['right' => 85, 'left' => 85], 'otoscopy' => $clear, 'diagnosis' => 'Tinnitus with hearing within normal limits.', 'plan' => "Sound enrichment at night\nReview in 2 months",
                    'journal' => [[$counselling, 'Tinnitus counselling', 'Explained what tinnitus is and is not. Given the sound therapy sheet.']]]]],

            // Pre-employment test
            ['name' => ['Usman', 'Ghani'], 'gender' => 'male', 'months' => 290, 'city' => 'Bahawalpur', 'history' => 'Pre-employment hearing test. No ear complaints.',
                'visits' => [['ago' => 4, 'right' => ['ac' => [5, 5, 0, 5, 5, 10]], 'left' => ['ac' => [5, 0, 5, 5, 10, 10]], 'otoscopy' => $clear, 'diagnosis' => 'Fit for work: hearing within normal limits.', 'plan' => 'No further action required']]],

            // Averages that fit no type: the report asks for a review
            ['name' => ['Shazia', 'Parveen'], 'gender' => 'female', 'months' => 625, 'city' => 'Bahawalpur', 'history' => 'Asks people to repeat, mostly on the phone. H/O high blood pressure.',
                'visits' => [['ago' => 8, 'draft' => true, 'right' => ['ac' => [25, 25, 20, 25, 25, 35], 'bc' => [20, 15, 15, 20, 20]], 'left' => ['ac' => [25, 20, 25, 25, 30, 35], 'bc' => [15, 20, 15, 20, 20]],
                    'tymp' => $normalTymps, 'otoscopy' => $clear, 'comments' => 'Tired by the end of the test. Bone conduction to be repeated.', 'diagnosis' => null, 'plan' => 'Repeat bone conduction with masking']]],

            // Bone conduction not done
            ['name' => ['Abdul', 'Sattar'], 'gender' => 'male', 'months' => 822, 'city' => 'Yazman', 'history' => 'Brought by his son. Hard of hearing for many years, first test.',
                'visits' => [['ago' => 50, 'right' => ['ac' => [45, 50, 55, 60, 70, 80]], 'left' => ['ac' => [50, 50, 60, 65, 70, 85]], 'otoscopy' => [['clear_canal', 'intact_tm'], ['wax_partial', '+T.M partly seen']], 'comments' => 'Left before bone conduction could be done.',
                    'diagnosis' => 'Bilateral moderate hearing loss, type not known yet.', 'plan' => 'Come back for bone conduction and tympanometry']]],

            // High-frequency monitoring during medicine that can harm hearing
            ['name' => ['Rabia', 'Aslam'], 'gender' => 'female', 'months' => 485, 'city' => 'Bahawalpur', 'doctor' => 'imran', 'history' => 'Hearing check before and during injections for tuberculosis.',
                'visits' => [
                    ['ago' => 95, 'right' => ['ac' => [10, 10, 10, 10, 15, 20], 'bc' => [5, 10, 10, 10, 10], 'hf' => [20, 25, 30, 35, 40]], 'left' => ['ac' => [10, 10, 10, 15, 15, 20], 'bc' => [5, 10, 10, 10, 15], 'hf' => [20, 25, 30, 40, 45]],
                        'tymp' => $normalTymps, 'diagnosis' => 'Baseline before treatment. Hearing within normal limits.', 'plan' => 'Repeat every 4 weeks during treatment'],
                    ['ago' => 21, 'right' => ['ac' => [10, 10, 10, 15, 20, 45], 'bc' => [5, 10, 10, 10, 15], 'hf' => [50, 55, 65, '70nr', '60nr']], 'left' => ['ac' => [10, 10, 15, 15, 20, 50], 'bc' => [5, 10, 10, 15, 15], 'hf' => [55, 60, 65, '70nr', '60nr']],
                        'diagnosis' => 'New high-frequency loss from 8 kHz up, both ears.', 'plan' => "Inform the treating doctor today\nRepeat in 2 weeks", 'journal' => [[$referral, 'Doctor informed', 'Called about the change at high frequencies. Treatment will be reviewed.']]],
                ]],

            // Hearing in noise
            ['name' => ['Naveed', 'Akram'], 'gender' => 'male', 'months' => 667, 'city' => 'Bahawalpur', 'email' => 'naveed.akram@example.pk', 'history' => 'School headmaster. Follows one person well but loses words in meetings.',
                'visits' => [['ago' => 37, 'right' => ['ac' => [25, 25, 30, 35, 50, 60], 'bc' => [20, 20, 25, 35, 45], 'mcl' => [null, 60, 65, 65, null, null], 'ucl' => [null, 95, 100, 100, null, null]], 'left' => ['ac' => [20, 25, 30, 40, 50, 60], 'bc' => [20, 20, 25, 35, 45], 'mcl' => [null, 60, 65, 70, null, null], 'ucl' => [null, 95, 100, 100, null, null]],
                    'tymp' => $normalTymps, 'reflexes' => ['right' => 90, 'left' => 90], 'otoscopy' => $clear, 'diagnosis' => 'Bilateral mild sensorineural hearing loss with difficulty in noise.', 'plan' => "Trial of open-fit hearing aids\nCommunication tips given",
                    'modules' => ['speech_table' => self::speech([30, 92, 70], [35, 88, 75]), 'quicksin' => ['condition' => 'binaural', 'level' => 70, 'lists' => [['list' => 1, 'correct' => 18], ['list' => 2, 'correct' => 17]]]]]]],

            // Wax, before and after
            ['name' => ['Saima', 'Riaz'], 'gender' => 'female', 'months' => 376, 'city' => 'Lodhran', 'history' => 'Right ear suddenly blocked after swimming.',
                'visits' => [
                    ['ago' => 25, 'right' => ['ac' => [35, 35, 30, 30, 35, 40], 'bc' => [10, 10, 10, 10, 10]], 'left' => ['ac' => [10, 10, 5, 10, 10, 15], 'bc' => [5, 5, 5, 5, 10]],
                        'tymp' => ['right' => [0.3, null, 0.1, null], 'left' => [1.0, -10, 0.7, 80]], 'otoscopy' => [['wax_occluding', 'not_visible'], ['clear_canal', 'intact_tm']],
                        'diagnosis' => 'Right conductive loss due to wax.', 'plan' => "Softening drops for 5 days\nWax removal, then re-test", 'modules' => []],
                    ['ago' => 11, 'right' => ['ac' => [10, 10, 10, 10, 10, 15], 'bc' => [5, 5, 10, 5, 10]], 'left' => ['ac' => [10, 10, 5, 10, 10, 15], 'bc' => [5, 5, 5, 5, 10]],
                        'tymp' => ['right' => [1.0, -10, 0.7, 80], 'left' => [1.0, -10, 0.7, 80]], 'otoscopy' => $clear, 'diagnosis' => 'Hearing back to normal after wax removal.', 'plan' => 'No cotton buds'],
                ]],
        ];
    }
}
