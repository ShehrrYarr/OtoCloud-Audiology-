<?php

namespace App\Console\Commands;

use App\Actions\Labs\ProvisionLab;
use App\Models\AcousticReflex;
use App\Models\Lab;
use App\Models\Plan;
use App\Support\Demo\SampleClinicData;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Load-test data: one busy clinic (default 5,000 clients / 20,000 sessions) plus many small
 * labs, written with bulk inserts. For a separate database only, e.g.
 *   DB_DATABASE=otocloud_perf php artisan migrate:fresh --seed && DB_DATABASE=otocloud_perf php artisan perf:seed
 */
class SeedPerformanceData extends Command
{
    protected $signature = 'perf:seed {--patients=5000} {--sessions=20000} {--small-labs=50} {--force : Allow on a database that is not named *_perf}';

    protected $description = 'Fill a separate database with busy-clinic data for performance checks';

    private const CHUNK = 1000;

    private array $profiles;

    public function handle(ProvisionLab $provision): int
    {
        abort_if(app()->isProduction(), 1, 'Never in production.');
        if (! str_ends_with((string) config('database.connections.'.config('database.default').'.database'), '_perf') && ! $this->option('force')) {
            $this->error('Refusing: point DB_DATABASE at a *_perf database (or pass --force).');

            return self::FAILURE;
        }

        $this->profiles = array_keys(SampleClinicData::PROFILES);
        $plan = Plan::where('slug', 'professional')->first();
        $password = bcrypt(config('otocloud.seed.password'));

        $busy = $provision->handle(
            ['name' => 'Busy Perf Clinic', 'code' => 'PRF', 'city' => 'Multan', 'plan_id' => $plan?->id, 'subscription_ends_at' => now()->addYear()],
            ['name' => 'Perf Admin', 'email' => 'admin@prf.test', 'password' => config('otocloud.seed.password')],
        );
        $this->info('Busy clinic…');
        $this->fillLab($busy, (int) $this->option('patients'), (int) $this->option('sessions'), $password, withPortal: 500);

        $small = (int) $this->option('small-labs');
        $bar = $this->output->createProgressBar($small);
        $this->info("{$small} small labs…");
        for ($i = 1; $i <= $small; $i++) {
            $lab = $provision->handle(
                ['name' => "Small Lab {$i}", 'code' => 'S'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'city' => 'Lahore', 'plan_id' => $plan?->id, 'subscription_ends_at' => now()->addMonths(6)],
                ['name' => "Small Admin {$i}", 'email' => "admin{$i}@small.test", 'password' => config('otocloud.seed.password')],
            );
            $this->fillLab($lab, 60, 150, $password, withPortal: 10);
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        \App\Models\Patient::refreshLastSessionAt(); // bulk inserts skip the model events

        foreach (['patients', 'audiology_sessions', 'audiogram_points', 'tympanometry_records', 'acoustic_reflexes', 'appointments', 'audit_logs'] as $table) {
            $this->line(str_pad($table, 22).number_format(DB::table($table)->count()));
        }

        return self::SUCCESS;
    }

    private function fillLab(Lab $lab, int $patients, int $sessions, string $password, int $withPortal): void
    {
        $now = now()->toDateTimeString();
        $start = Carbon::now()->subYears(6);

        // Patients (and portal accounts for the first few)
        $rows = [];
        for ($p = 1; $p <= $patients; $p++) {
            $created = $start->copy()->addMinutes(intdiv(6 * 365 * 24 * 60, max(1, $patients)) * $p);
            $rows[] = [
                'lab_id' => $lab->id,
                'person_id' => $created->format('dmy').str_pad((string) $p, 4, '0', STR_PAD_LEFT),
                'first_name' => fake()->firstName(), 'last_name' => fake()->lastName(),
                'birth_date' => fake()->dateTimeBetween('-85 years', '-3 years')->format('Y-m-d'),
                'gender' => fake()->randomElement(['male', 'female']),
                'mobile' => '+923'.fake()->numerify('#########'), 'phone' => null,
                'cnic' => fake()->numerify('3############'),
                'email' => null, 'city' => fake()->randomElement(['Multan', 'Lahore', 'Bahawalpur', 'Karachi']),
                'country' => 'Pakistan', 'with_schedule_today' => false,
                'created_at' => $created->toDateTimeString(), 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('patients')->insert($chunk);
        }
        $patientIds = DB::table('patients')->where('lab_id', $lab->id)->orderBy('id')->pluck('id')->all();

        $users = [];
        foreach (array_slice($patientIds, 0, $withPortal) as $i => $patientId) {
            $users[] = ['lab_id' => $lab->id, 'name' => "Portal {$i}", 'email' => "p{$i}.{$lab->code}@perf.test", 'phone' => null, 'cnic' => null,
                'password' => $password, 'role' => 'customer', 'is_demo' => false, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($users, self::CHUNK) as $chunk) {
            DB::table('users')->insert($chunk);
        }
        $userIds = DB::table('users')->where('lab_id', $lab->id)->where('role', 'customer')->orderBy('id')->pluck('id')->all();
        foreach ($userIds as $i => $userId) {
            DB::table('patients')->where('id', $patientIds[$i])->update(['user_id' => $userId]);
        }

        // Sessions, spread over six years, with their points, tymps and reflexes
        for ($offset = 0; $offset < $sessions; $offset += self::CHUNK) {
            $batch = [];
            $count = min(self::CHUNK, $sessions - $offset);
            for ($s = 0; $s < $count; $s++) {
                $at = $start->copy()->addMinutes(random_int(0, 6 * 365 * 24 * 60));
                $batch[] = [
                    'lab_id' => $lab->id, 'patient_id' => $patientIds[array_rand($patientIds)],
                    'examiner_name' => 'ADM', 'protocol_name' => 'Diagnostic Suite', 'session_datetime' => $at->toDateTimeString(),
                    'diagnosis' => 'Generated for load testing.', 'status' => random_int(1, 10) > 1 ? 'final' : 'draft',
                    'created_at' => $at->toDateTimeString(), 'updated_at' => $now,
                ];
            }
            $firstId = (int) DB::table('audiology_sessions')->max('id') + 1;
            DB::table('audiology_sessions')->insert($batch);
            $ids = DB::table('audiology_sessions')->where('lab_id', $lab->id)->where('id', '>=', $firstId)->orderBy('id')->get(['id', 'patient_id', 'session_datetime']);

            $points = $tymps = $reflexes = [];
            foreach ($ids as $session) {
                $profile = $this->profiles[array_rand($this->profiles)];
                foreach (SampleClinicData::PROFILES[$profile] as $key => $thresholds) {
                    [$side, $kind] = explode('_', $key);
                    foreach ($thresholds as $frequency => $db) {
                        $points[] = ['lab_id' => $lab->id, 'audiology_session_id' => $session->id, 'ear' => $side, 'conduction' => $kind, 'transducer' => $kind === 'air' ? 'phone' : 'bone',
                            'stimulus' => 'tone', 'masked' => false, 'curve_type' => 'HL', 'frequency_hz' => $frequency, 'db_hl' => $db, 'no_response' => false, 'created_at' => $now, 'updated_at' => $now];
                    }
                }
                foreach (SampleClinicData::TYMPS[$profile] as $ear => [$volume, $pressure, $compliance, $gradient]) {
                    $tymps[] = ['lab_id' => $lab->id, 'audiology_session_id' => $session->id, 'patient_id' => $session->patient_id, 'probe_hz' => 226, 'ear' => $ear,
                        'volume_ml' => $volume, 'pressure_dapa' => $pressure, 'compliance_ml' => $compliance, 'gradient_dapa' => $gradient,
                        'recorded_at' => $session->session_datetime, 'created_at' => $now, 'updated_at' => $now];
                    foreach (AcousticReflex::FREQUENCIES as $frequency) {
                        $reflexes[] = ['lab_id' => $lab->id, 'audiology_session_id' => $session->id, 'ear' => $ear, 'mode' => 'ipsi', 'frequency_hz' => $frequency,
                            'threshold_db' => 90, 'absent' => false, 'created_at' => $now, 'updated_at' => $now];
                    }
                }
            }
            foreach ([['audiogram_points', $points], ['tympanometry_records', $tymps], ['acoustic_reflexes', $reflexes]] as [$table, $data]) {
                foreach (array_chunk($data, self::CHUNK) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        }

        // Appointments around today, and an audit trail
        $appointments = $audit = [];
        foreach (range(1, max(20, intdiv($patients, 5))) as $i) {
            $at = now()->subDays(60)->addHours(random_int(0, 120 * 24));
            $appointments[] = ['lab_id' => $lab->id, 'patient_id' => $patientIds[array_rand($patientIds)], 'reference' => strtoupper(Str::random(10)),
                'service_type' => 'full_audiometry', 'scheduled_at' => $at->toDateTimeString(), 'duration_minutes' => 30,
                'status' => $at->isPast() ? 'completed' : 'confirmed', 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (range(1, max(50, $patients)) as $i) {
            $audit[] = ['lab_id' => $lab->id, 'user_id' => null, 'action' => fake()->randomElement(['patient.updated', 'session.updated', 'auth.login', 'report.printed']),
                'description' => 'Generated for load testing', 'ip_address' => '127.0.0.1', 'created_at' => $start->copy()->addMinutes(random_int(0, 6 * 365 * 24 * 60))->toDateTimeString()];
        }
        foreach ([['appointments', $appointments], ['audit_logs', $audit]] as [$table, $data]) {
            foreach (array_chunk($data, self::CHUNK) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }
}
