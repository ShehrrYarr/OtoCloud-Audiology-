<?php

namespace App\DeviceTests;

use App\Enums\SessionStatus;
use App\Models\AudiologySession;
use App\Models\DeviceTest;
use App\Models\HelperConnection;
use App\Models\Patient;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Receives tests from the helper app and files them under a client. */
class DeviceTestInbox
{
    public function __construct(private ClientMatcher $matcher, private AuditLogger $audit) {}

    /**
     * Stores one checked test (see DeviceTestRules).
     *
     * @return 'already'|'filed'|'waiting'
     */
    public function receive(HelperConnection $connection, array $data): string
    {
        // The device sends its whole list each time, so the same test can arrive twice.
        if (DeviceTest::where('device_test_id', $data['id'])->exists()) {
            return 'already';
        }

        $person = $data['patient'];

        try {
            return DB::transaction(function () use ($connection, $data, $person) {
                $test = new DeviceTest([
                    'helper_connection_id' => $connection->id,
                    'device_test_id' => $data['id'],
                    'type' => $data['type'],
                    'ear' => $data['ear'],
                    'tested_at' => $data['tested_at'],
                    'patient_number' => $person['number'] ?? null,
                    'patient_name' => trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')) ?: null,
                    'patient_birth_date' => $person['birth_date'] ?? null,
                    'payload_json' => collect($data)->except(['id', 'type', 'ear', 'tested_at', 'patient'])->all(),
                ]);
                $test->review_json = $test->sentReview();
                $test->save();

                if (! $client = $this->matcher->certain($test)) {
                    return 'waiting';
                }
                $this->file($test, $client, 'auto');

                return 'filed';
            });
        } catch (UniqueConstraintViolationException) {
            return 'already'; // two computers sent it at the same moment
        }
    }

    /** Puts the test into the client's session of that day; starts a draft session if there is none. */
    public function file(DeviceTest $test, Patient $client, string $by = 'user'): void
    {
        DB::transaction(function () use ($test, $client, $by) {
            $session = $client->audiologySessions()->whereDate('session_datetime', $test->tested_at)->latest('session_datetime')->first();
            $created = $session === null;
            $session ??= AudiologySession::create([
                'patient_id' => $client->id, 'session_datetime' => $test->tested_at, 'status' => SessionStatus::Draft,
            ]);

            $test->update([
                'patient_id' => $client->id, 'audiology_session_id' => $session->id, 'session_created' => $created,
                'filed_by' => $by, 'filed_at' => now(), 'dismissed_at' => null,
            ]);
            $this->audit->log('device_test.filed', $test, $test->label().($by === 'auto' ? ' filed automatically for ' : ' filed for ').$client->full_name);
        });
    }

    /** Back to the waiting list, e.g. after choosing the wrong client. */
    public function putBack(DeviceTest $test): void
    {
        DB::transaction(function () use ($test) {
            $session = $test->session;
            $client = $test->patient;
            $startedHere = $test->session_created;
            // Marks and results were decided for this client, so they don't stay either.
            // Marks that already came with the test do.
            $test->update([
                'patient_id' => null, 'audiology_session_id' => null, 'session_created' => false, 'review_json' => $test->sentReview(),
                'filed_by' => null, 'filed_at' => null, 'dismissed_at' => null,
            ]);
            if ($client) {
                $this->audit->log('device_test.unfiled', $test, $test->label().' taken away from '.$client->full_name);
            }
            if ($session && $startedHere) {
                $this->removeIfEmpty($session);
            }
        });
    }

    public function dismiss(DeviceTest $test): void
    {
        $test->update(['dismissed_at' => now()]);
        $this->audit->log('device_test.dismissed', $test, $test->label().' removed from the waiting list');
    }

    /** A session that was started only for a wrongly filed test should not stay behind on that client. */
    private function removeIfEmpty(AudiologySession $session): void
    {
        $written = $session->comments || $session->diagnosis || $session->recommendations || $session->report_json;
        $measured = $session->deviceTests()->exists() || $session->modules()->exists() || $session->audiogramPoints()->exists()
            || $session->tympanometryRecords()->exists() || $session->acousticReflexes()->exists();

        if (! $written && ! $measured) {
            $session->delete();

            return;
        }
        // The next test that leaves this session checks again.
        $session->deviceTests()->first()?->update(['session_created' => true]);
    }
}
