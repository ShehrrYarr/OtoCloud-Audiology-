<?php

namespace App\Support\Demo;

use App\Enums\AppointmentStatus;
use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\JournalEntryType;
use App\Enums\ServiceType;
use App\Enums\SessionStatus;
use App\Enums\Transducer;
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
use App\Services\PortalAccountManager;
use App\Support\ClinicClock;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Realistic clinic data for seeding and for `php artisan demo:reset`.
 *
 * Aswad Fatima's audiogram and tympanogram are transcribed from the clinic's
 * OtoAccess screenshots (print preview + Tymp 226 Hz screen).
 */
class SampleClinicData
{
    /**
     * Thresholds in dB HL by frequency. Keys: right_air, right_bone, left_air, left_bone.
     *
     * @var array<string, array<string, array<int, int>>>
     */
    public const PROFILES = [
        // Aswad Fatima — mild conductive loss, both ears (from the print preview).
        'aswad' => [
            'right_air' => [250 => 35, 500 => 40, 1000 => 30, 2000 => 30, 4000 => 35, 8000 => 40],
            'right_bone' => [250 => 10, 500 => 10, 1000 => 15, 2000 => 15, 4000 => 10],
            'left_air' => [250 => 30, 500 => 30, 1000 => 40, 2000 => 35, 4000 => 30, 8000 => 30],
            'left_bone' => [250 => 10, 500 => 10, 1000 => 15, 2000 => 15, 4000 => 10],
        ],
        'normal' => [
            'right_air' => [250 => 10, 500 => 10, 1000 => 5, 2000 => 10, 4000 => 15, 8000 => 15],
            'right_bone' => [500 => 5, 1000 => 5, 2000 => 10, 4000 => 10],
            'left_air' => [250 => 10, 500 => 5, 1000 => 10, 2000 => 10, 4000 => 10, 8000 => 20],
            'left_bone' => [500 => 5, 1000 => 5, 2000 => 5, 4000 => 10],
        ],
        'presbycusis' => [
            'right_air' => [250 => 20, 500 => 25, 1000 => 30, 2000 => 45, 4000 => 60, 8000 => 70],
            'right_bone' => [500 => 20, 1000 => 30, 2000 => 40, 4000 => 55],
            'left_air' => [250 => 20, 500 => 20, 1000 => 30, 2000 => 50, 4000 => 65, 8000 => 75],
            'left_bone' => [500 => 20, 1000 => 25, 2000 => 45, 4000 => 60],
        ],
        'noise_notch' => [
            'right_air' => [250 => 15, 500 => 15, 1000 => 15, 2000 => 20, 3000 => 40, 4000 => 55, 6000 => 35, 8000 => 25],
            'right_bone' => [500 => 10, 1000 => 15, 2000 => 20, 4000 => 50],
            'left_air' => [250 => 10, 500 => 15, 1000 => 15, 2000 => 25, 3000 => 45, 4000 => 60, 6000 => 40, 8000 => 30],
            'left_bone' => [500 => 10, 1000 => 15, 2000 => 20, 4000 => 55],
        ],
        'moderate_snhl' => [
            'right_air' => [250 => 40, 500 => 45, 1000 => 50, 2000 => 55, 4000 => 60, 8000 => 65],
            'right_bone' => [500 => 40, 1000 => 45, 2000 => 55, 4000 => 60],
            'left_air' => [250 => 35, 500 => 45, 1000 => 50, 2000 => 50, 4000 => 55, 8000 => 60],
            'left_bone' => [500 => 40, 1000 => 45, 2000 => 50, 4000 => 55],
        ],
    ];

    /** Tympanometry (226 Hz) by profile: [volume ml, pressure daPa, compliance ml, gradient daPa]. */
    public const TYMPS = [
        'aswad' => ['right' => [0.70, -28, 0.33, 96], 'left' => [0.57, -160, 0.35, 156]],
        'normal' => ['right' => [1.10, -10, 0.80, 80], 'left' => [1.05, 5, 0.75, 85]],
        'presbycusis' => ['right' => [1.30, -20, 0.90, 90], 'left' => [1.25, -15, 0.85, 95]],
        'noise_notch' => ['right' => [1.20, 0, 1.00, 75], 'left' => [1.15, -5, 0.95, 80]],
        'moderate_snhl' => ['right' => [0.95, -40, 0.60, 110], 'left' => [1.00, -35, 0.55, 105]],
    ];

    /**
     * Clinic roster (names/IDs from the clinic's OtoAccess client list).
     *
     * @var list<array<string, mixed>>
     */
    public const PATIENTS = [
        ['person_id' => '04121701', 'first_name' => 'Aswad', 'last_name' => 'Fatima', 'gender' => 'female', 'birth_date' => '2015-11-02', 'mobile' => '0300-1234501', 'cnic' => '31202-1234501-2', 'email' => 'aswad.fatima@example.pk', 'city' => 'Bahawalpur', 'profile' => 'aswad', 'session_at' => '2017-12-04 14:50:24', 'portal' => true],
        ['person_id' => '14021802', 'first_name' => 'Fazal', 'last_name' => 'Kareem', 'gender' => 'male', 'birth_date' => '1958-03-14', 'mobile' => '0301-2345602', 'cnic' => '31202-2345602-1', 'email' => null, 'city' => 'Bahawalpur', 'profile' => 'presbycusis', 'session_at' => '2018-02-14 10:15:00', 'portal' => true],
        ['person_id' => '16021801', 'first_name' => 'Muhammad', 'last_name' => 'Ali', 'gender' => 'male', 'birth_date' => '1984-07-21', 'mobile' => '0321-3456703', 'cnic' => '31202-3456703-5', 'email' => 'm.ali@example.pk', 'city' => 'Bahawalpur', 'profile' => 'noise_notch', 'session_at' => '2018-02-16 11:30:00', 'portal' => true],
        ['person_id' => '19021801', 'first_name' => 'Ali', 'last_name' => 'Ijaz', 'gender' => 'male', 'birth_date' => '1992-01-09', 'mobile' => '0333-4567804', 'cnic' => null, 'email' => null, 'city' => 'Ahmadpur East', 'profile' => 'normal', 'session_at' => '2018-02-19 09:45:00', 'portal' => false],
        ['person_id' => '19021802', 'first_name' => 'Muhammad', 'last_name' => 'Imran', 'gender' => 'male', 'birth_date' => '1976-11-30', 'mobile' => '0345-5678905', 'cnic' => '31205-5678905-7', 'email' => null, 'city' => 'Bahawalpur', 'profile' => 'moderate_snhl', 'session_at' => '2018-02-19 12:00:00', 'portal' => false],
        ['person_id' => '21021801', 'first_name' => 'Muhammad', 'last_name' => 'Javed', 'gender' => 'male', 'birth_date' => '1969-05-02', 'mobile' => '0300-6789006', 'cnic' => null, 'email' => null, 'city' => 'Lodhran', 'profile' => 'presbycusis', 'session_at' => '2018-02-21 10:00:00', 'portal' => false],
        ['person_id' => '21021802', 'first_name' => 'Kanzal', 'last_name' => 'Umair', 'gender' => 'female', 'birth_date' => '2010-08-17', 'mobile' => '0302-7890107', 'cnic' => null, 'email' => null, 'city' => 'Bahawalpur', 'profile' => 'normal', 'session_at' => '2018-02-21 15:20:00', 'portal' => false],
        ['person_id' => '22021801', 'first_name' => 'Muhammad', 'last_name' => 'Shahid', 'gender' => 'male', 'birth_date' => '1988-12-05', 'mobile' => '0312-8901208', 'cnic' => null, 'email' => null, 'city' => 'Hasilpur', 'profile' => 'noise_notch', 'session_at' => '2018-02-22 11:10:00', 'portal' => false],
        ['person_id' => '20122601', 'first_name' => 'Safdar', 'last_name' => 'Ali', 'gender' => 'male', 'birth_date' => '2000-12-20', 'mobile' => null, 'cnic' => null, 'email' => null, 'city' => null, 'profile' => null, 'session_at' => null, 'portal' => false],
    ];

    /**
     * Fictional referring doctors at real Bahawalpur-area hospitals. The last one is archived
     * to show how a doctor who stopped referring stays on their old clients.
     *
     * @var array<string, array<string, mixed>>
     */
    public const DOCTORS = [
        'raza' => ['name' => 'Dr. Ahmed Raza Khan', 'specialty' => 'ENT specialist', 'hospital' => 'Bahawal Victoria Hospital', 'city' => 'Bahawalpur', 'phone' => '0300-7810011', 'email' => 'ahmed.raza@example.pk'],
        'sadia' => ['name' => 'Dr. Sadia Malik', 'specialty' => 'Paediatrician', 'hospital' => 'Children Hospital', 'city' => 'Bahawalpur', 'phone' => '0301-7810022', 'email' => null],
        'imran' => ['name' => 'Dr. Imran Bashir', 'specialty' => 'General physician', 'hospital' => 'THQ Hospital', 'city' => 'Ahmadpur East', 'phone' => '0333-7810033', 'email' => null],
        'nadia' => ['name' => 'Dr. Nadia Qureshi', 'specialty' => 'Neurologist', 'hospital' => 'Bahawal Victoria Hospital', 'city' => 'Bahawalpur', 'phone' => null, 'email' => 'nadia.qureshi@example.pk'],
        'tariq' => ['name' => 'Dr. Tariq Mehmood', 'specialty' => 'ENT specialist', 'hospital' => 'DHQ Hospital', 'city' => 'Lodhran', 'phone' => '0345-7810055', 'email' => null],
        'ayesha' => ['name' => 'Ayesha Siddiqui', 'specialty' => 'Speech therapist', 'hospital' => 'Sunrise Rehab Centre', 'city' => 'Bahawalpur', 'phone' => null, 'email' => null, 'archived' => true],
    ];

    /** Who referred each sample client (Person ID => doctor); others walked in. */
    public const REFERRALS = [
        '04121701' => 'sadia', '14021802' => 'raza', '16021801' => 'raza', '19021801' => 'imran',
        '19021802' => 'nadia', '21021801' => 'tariq', '21021802' => 'sadia', '22021801' => 'ayesha',
    ];

    public function __construct(
        private TenantContext $tenant,
        private PortalAccountManager $portal,
    ) {}

    /**
     * Fill a lab with the sample roster, sessions, journals and appointments.
     *
     * @param  list<string>|null  $onlyPersonIds  restrict to a subset of the roster
     */
    public function populate(Lab $lab, string $password, bool $demo = false, ?array $onlyPersonIds = null): void
    {
        $this->tenant->run($lab->id, function () use ($lab, $password, $demo, $onlyPersonIds) {
            $admin = $lab->admin;
            $doctors = collect(self::DOCTORS)->map(fn (array $d) => Doctor::create([
                ...collect($d)->except('archived')->all(),
                'archived_at' => ($d['archived'] ?? false) ? now()->subDays(20) : null,
            ]));

            foreach (self::PATIENTS as $index => $row) {
                if ($onlyPersonIds !== null && ! in_array($row['person_id'], $onlyPersonIds, true)) {
                    continue;
                }

                $patient = Patient::create([
                    'person_id' => $row['person_id'],
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'initials' => mb_substr($row['first_name'], 0, 1).mb_substr($row['last_name'], 0, 1),
                    'birth_date' => $row['birth_date'],
                    'gender' => $row['gender'],
                    'mobile' => $row['mobile'],
                    'cnic' => $row['cnic'],
                    'email' => $row['email'],
                    'city' => $row['city'],
                    'country' => 'Pakistan',
                    'state' => $row['city'] ? 'Punjab' : null,
                    'category_1' => Carbon::parse($row['birth_date'])->age < 18 ? 'Paediatric' : 'Adult',
                    'with_schedule_today' => $index === 0,
                    'referring_doctor_id' => isset(self::REFERRALS[$row['person_id']]) ? $doctors[self::REFERRALS[$row['person_id']]]->id : null,
                ]);
                // Spread referrals over the last weeks, so the dashboard's 90-day list is never empty.
                if ($patient->referring_doctor_id) {
                    $patient->forceFill(['referred_at' => now()->subDays(3 + $index * 9)])->saveQuietly();
                }

                if ($row['portal']) {
                    $user = $this->portal->setCredentials($patient, $password);
                    $user->forceFill(['is_demo' => $demo])->save();
                }

                if ($row['profile']) {
                    $this->addSession($patient, $row['profile'], Carbon::parse($row['session_at']), $admin?->name);
                }

                $this->addJournal($patient, $admin, $row);
                $this->addAppointment($patient, $index);
            }
        });
    }

    public function addSession(Patient $patient, string $profile, Carbon $at, ?string $examiner): AudiologySession
    {
        $session = AudiologySession::create([
            'patient_id' => $patient->id,
            'examiner_name' => $examiner ? 'ADM' : null,
            'protocol_name' => 'Diagnostic Suite',
            'session_datetime' => $at,
            'comments' => $profile === 'aswad' ? 'Child cooperative. Results reliable.' : null,
            'diagnosis' => match ($profile) {
                'aswad' => 'Mild conductive hearing loss, both ears.',
                'presbycusis' => 'Bilateral sloping sensorineural hearing loss consistent with presbycusis.',
                'noise_notch' => 'Bilateral 4 kHz notch suggestive of noise exposure.',
                'moderate_snhl' => 'Bilateral moderate sensorineural hearing loss.',
                default => 'Hearing within normal limits, both ears.',
            },
            'report_json' => $profile === 'aswad' ? ['text' => [
                'history' => ['text' => 'Parents report the child often asks for repetition and turns up the television. H/O repeated colds. No H/O ear discharge. No family H/O hearing loss.', 'auto' => ''],
            ]] : null,
            'recommendations' => match ($profile) {
                'aswad' => 'ENT referral for middle-ear assessment. Re-test after treatment.',
                'presbycusis', 'moderate_snhl' => 'Hearing aid trial, both ears. Review in 3 months.',
                'noise_notch' => 'Hearing protection counselling. Annual monitoring.',
                default => 'No further action required.',
            },
            'status' => SessionStatus::Final,
        ]);

        foreach (self::PROFILES[$profile] as $key => $thresholds) {
            [$side, $kind] = explode('_', $key);
            foreach ($thresholds as $frequency => $db) {
                AudiogramPoint::create([
                    'audiology_session_id' => $session->id,
                    'ear' => $side === 'right' ? Ear::Right : Ear::Left,
                    'conduction' => $kind === 'air' ? Conduction::Air : Conduction::Bone,
                    'transducer' => $kind === 'air' ? Transducer::Phone : Transducer::Bone,
                    'curve_type' => CurveType::HL,
                    'frequency_hz' => $frequency,
                    'db_hl' => $db,
                ]);
            }
        }

        foreach (self::TYMPS[$profile] as $ear => [$volume, $pressure, $compliance, $gradient]) {
            TympanometryRecord::create([
                'audiology_session_id' => $session->id,
                'patient_id' => $patient->id,
                'probe_hz' => 226,
                'ear' => $ear,
                'volume_ml' => $volume,
                'pressure_dapa' => $pressure,
                'compliance_ml' => $compliance,
                'gradient_dapa' => $gradient,
                'recorded_at' => $at,
            ]);

            foreach (AcousticReflex::FREQUENCIES as $frequency) {
                $absent = $profile === 'aswad';
                AcousticReflex::create([
                    'audiology_session_id' => $session->id,
                    'ear' => $ear,
                    'mode' => 'ipsi',
                    'frequency_hz' => $frequency,
                    'threshold_db' => $absent ? null : 85 + ($frequency >= 2000 ? 5 : 0),
                    'absent' => $absent,
                ]);
            }
        }

        if ($profile === 'aswad') {
            $this->addExtendedTests($session);
        }

        return $session;
    }

    /** @param array<string, mixed> $row */
    private function addJournal(Patient $patient, ?User $admin, array $row): void
    {
        PatientJournal::create([
            'patient_id' => $patient->id,
            'author_user_id' => $admin?->id,
            'entry_type' => JournalEntryType::Note,
            'title' => 'Client registered',
            'body' => 'Case history taken. Referred by '.($row['profile'] === 'aswad' ? 'paediatrician' : 'self').'.',
            'recorded_at' => $row['session_at'] ? Carbon::parse($row['session_at'])->subMinutes(20) : ClinicClock::now(),
        ]);

        if ($row['profile'] && $row['profile'] !== 'normal') {
            PatientJournal::create([
                'patient_id' => $patient->id,
                'author_user_id' => $admin?->id,
                'entry_type' => JournalEntryType::Counseling,
                'title' => 'Results explained',
                'body' => 'Audiogram and tympanogram explained to the client/family using the speech banana overlay.',
                'visible_to_patient' => true,
                'recorded_at' => Carbon::parse($row['session_at'])->addMinutes(40),
            ]);
        }
    }

    private function addAppointment(Patient $patient, int $index): void
    {
        if ($index > 4) {
            return;
        }

        Appointment::create([
            'patient_id' => $patient->id,
            'service_type' => [ServiceType::FullAudiometry, ServiceType::HearingAidFitting, ServiceType::Tympanometry, ServiceType::Consultation, ServiceType::HearingScreening][$index],
            'scheduled_at' => ClinicClock::now()->addDays($index + 1)->setTime(10 + $index, 0),
            'status' => $index % 2 === 0 ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
            'notes' => $index === 0 ? 'Post-treatment re-test.' : null,
        ]);
    }

    /** Speech, DPOAE and ABRIS results for the sample client, so demo reports show every block type. */
    private function addExtendedTests(AudiologySession $session): void
    {
        $modules = [
            'otoscopy' => ['right_findings' => ['clear_canal', 'dull_tm'], 'left_findings' => ['clear_canal', 'dull_tm']],
            'tuning_fork' => [
                'frequency' => 512, 'weber' => 'central',
                'results' => ['right' => ['rinne' => 'negative'], 'left' => ['rinne' => 'negative']],
            ],
            'speech_table' => [
                'material' => 'PB-K word lists', 'presentation' => 'recorded', 'transducer' => 'phones',
                'results' => [
                    'right' => ['srt' => 35, 'wrs' => 92, 'wrs_level' => 70, 'mcl' => 70, 'ucl' => 105],
                    'left' => ['srt' => 30, 'wrs' => 96, 'wrs_level' => 65, 'mcl' => 65, 'ucl' => 105],
                ],
            ],
            'speech_graph' => [
                'material' => 'PB-K word lists', 'transducer' => 'phones',
                'points' => [
                    ['condition' => 'right', 'level' => 40, 'score' => 30], ['condition' => 'right', 'level' => 50, 'score' => 64],
                    ['condition' => 'right', 'level' => 60, 'score' => 84], ['condition' => 'right', 'level' => 70, 'score' => 92],
                    ['condition' => 'left', 'level' => 35, 'score' => 28], ['condition' => 'left', 'level' => 45, 'score' => 70],
                    ['condition' => 'left', 'level' => 55, 'score' => 90], ['condition' => 'left', 'level' => 65, 'score' => 96],
                ],
            ],
            'wr_comments' => ['general' => 'Good word recognition at comfortable levels, consistent with a conductive component.', 'reliability' => 'good'],
            'dpoae' => [
                'l1' => 65, 'l2' => 55, 'ratio' => 1.22, 'snr_criterion' => 6,
                'bands' => [
                    'right' => [1000 => ['dp' => -2.1, 'noise' => -6.0], 2000 => ['dp' => 0.4, 'noise' => -8.2], 3000 => ['dp' => -4.0, 'noise' => -9.1], 4000 => ['dp' => -7.5, 'noise' => -10.4], 6000 => ['dp' => -9.0, 'noise' => -11.2]],
                    'left' => [1000 => ['dp' => -1.0, 'noise' => -5.2], 2000 => ['dp' => 2.6, 'noise' => -7.8], 3000 => ['dp' => 1.1, 'noise' => -9.6], 4000 => ['dp' => -1.4, 'noise' => -10.0], 6000 => ['dp' => -6.2, 'noise' => -12.0]],
                ],
                'summary' => ['right' => ['result' => 'refer', 'notes' => 'Reduced emissions, middle-ear involvement'], 'left' => ['result' => 'pass']],
            ],
            'abris' => [
                'protocol' => 'ABRIS 35 dB nHL', 'state' => 'quiet',
                'results' => ['right' => ['result' => 'pass', 'level' => 35, 'time' => 84, 'artifacts' => 6], 'left' => ['result' => 'pass', 'level' => 35, 'time' => 66, 'artifacts' => 4]],
            ],
        ];

        foreach ($modules as $key => $payload) {
            DiagnosticModuleData::create(['audiology_session_id' => $session->id, 'module_key' => $key, 'payload_json' => $payload]);
        }
    }
}
