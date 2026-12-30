<?php

namespace App\Offline;

use App\Models;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/**
 * Everything that is kept the same on a clinic's laptop and on the website, in an order in
 * which a record never comes before the ones it refers to.
 *
 * fields    columns copied as they are
 * refs      columns that point to another record => its type (sent as that record's permanent number)
 * required  refs without which the record cannot exist
 * natural   columns that identify the record by themselves. Both sides then give it the same
 *           permanent number, e.g. one point per ear, symbol and frequency of a session.
 */
final class SyncTypes
{
    /** Raised when an older laptop program could no longer understand what the website sends. */
    public const FORMAT = 1;

    public const ALL = [
        'lab' => [
            'model' => Models\Lab::class,
            'fields' => ['name', 'phone', 'email', 'address', 'city', 'logo_path', 'signature_path', 'settings_json'],
        ],
        'helper' => [
            'model' => Models\HelperConnection::class,
            'fields' => ['name', 'token_hash', 'created_at'],
        ],
        'doctor' => [
            'model' => Models\Doctor::class,
            'fields' => ['name', 'search_key', 'specialty', 'hospital', 'city', 'phone', 'email', 'archived_at', 'created_at'],
        ],
        'user' => [
            'model' => Models\User::class,
            'fields' => ['name', 'email', 'phone', 'cnic', 'password', 'role', 'hearing_scale', 'created_at'],
        ],
        'template' => [
            'model' => Models\ReportTemplate::class,
            'fields' => ['name', 'description', 'layout_json', 'is_favourite', 'created_at'],
        ],
        'patient' => [
            'model' => Models\Patient::class,
            'fields' => [
                'person_id', 'previous_ids', 'first_name', 'last_name', 'initials', 'birth_date', 'gender', 'picture_path',
                'phone', 'mobile', 'fax', 'email', 'cnic', 'address', 'address2', 'zipcode', 'city', 'country', 'state', 'county',
                'category_1', 'category_2', 'with_schedule_today', 'referred_at', 'created_at',
            ],
            'refs' => ['user_id' => 'user', 'referring_doctor_id' => 'doctor'],
        ],
        'journal' => [
            'model' => Models\PatientJournal::class,
            'fields' => ['entry_type', 'title', 'body', 'visible_to_patient', 'recorded_at', 'created_at'],
            'refs' => ['patient_id' => 'patient', 'author_user_id' => 'user'],
            'required' => ['patient_id'],
        ],
        'appointment' => [
            'model' => Models\Appointment::class,
            'fields' => ['reference', 'service_type', 'scheduled_at', 'duration_minutes', 'status', 'notes', 'created_at'],
            'refs' => ['patient_id' => 'patient'],
            'required' => ['patient_id'],
        ],
        'session' => [
            'model' => Models\AudiologySession::class,
            'fields' => [
                'examiner_name', 'protocol_name', 'session_datetime', 'comments', 'diagnosis', 'recommendations',
                'report_json', 'counseling_overlays_json', 'status', 'created_at',
            ],
            'refs' => ['patient_id' => 'patient'],
            'required' => ['patient_id'],
        ],
        'point' => [
            'model' => Models\AudiogramPoint::class,
            'fields' => [
                'ear', 'conduction', 'transducer', 'stimulus', 'masked', 'masking_level_db', 'curve_type',
                'frequency_hz', 'db_hl', 'no_response', 'created_at',
            ],
            'refs' => ['audiology_session_id' => 'session'],
            'required' => ['audiology_session_id'],
            'natural' => ['audiology_session_id', 'ear', 'conduction', 'curve_type', 'masked', 'frequency_hz'],
        ],
        'tymp' => [
            'model' => Models\TympanometryRecord::class,
            'fields' => [
                'probe_hz', 'ear', 'volume_ml', 'pressure_dapa', 'compliance_ml', 'gradient_dapa', 'jerger_type',
                'curve_points_json', 'recorded_at', 'created_at',
            ],
            'refs' => ['audiology_session_id' => 'session', 'patient_id' => 'patient'],
            'required' => ['patient_id'],
            'natural' => ['audiology_session_id', 'probe_hz', 'ear'],
        ],
        'reflex' => [
            'model' => Models\AcousticReflex::class,
            'fields' => ['ear', 'mode', 'frequency_hz', 'threshold_db', 'absent', 'created_at'],
            'refs' => ['audiology_session_id' => 'session'],
            'required' => ['audiology_session_id'],
            'natural' => ['audiology_session_id', 'ear', 'mode', 'frequency_hz'],
        ],
        'module' => [
            'model' => Models\DiagnosticModuleData::class,
            'fields' => ['module_key', 'payload_json', 'attachment_path', 'created_at'],
            'refs' => ['audiology_session_id' => 'session'],
            'required' => ['audiology_session_id'],
            'natural' => ['audiology_session_id', 'module_key'],
        ],
        'device_test' => [
            'model' => Models\DeviceTest::class,
            'fields' => [
                'device_test_id', 'type', 'ear', 'tested_at', 'patient_number', 'patient_name', 'patient_birth_date',
                'payload_json', 'review_json', 'session_created', 'filed_by', 'filed_at', 'dismissed_at', 'created_at',
            ],
            'refs' => ['patient_id' => 'patient', 'audiology_session_id' => 'session'],
            'natural' => ['device_test_id'],
        ],
    ];

    /** What disappears together with a record: [type, column]. */
    public const CHILDREN = [
        'patient' => [['journal', 'patient_id'], ['appointment', 'patient_id'], ['session', 'patient_id'], ['tymp', 'patient_id'], ['device_test', 'patient_id']],
        'session' => [['point', 'audiology_session_id'], ['tymp', 'audiology_session_id'], ['reflex', 'audiology_session_id'], ['module', 'audiology_session_id'], ['device_test', 'audiology_session_id']],
    ];

    public static function typeOf(Model $model): ?string
    {
        static $byClass = null;
        $byClass ??= array_flip(array_map(fn ($t) => $t['model'], self::ALL));

        return $byClass[$model::class] ?? null;
    }

    /** @return class-string<Model> */
    public static function model(string $type): string
    {
        return self::ALL[$type]['model'];
    }

    /** @return array<string, string> */
    public static function refs(string $type): array
    {
        return self::ALL[$type]['refs'] ?? [];
    }

    /** @return list<string> */
    public static function columns(string $type): array
    {
        return [...self::ALL[$type]['fields'], ...array_keys(self::refs($type))];
    }

    public static function labColumn(string $type): string
    {
        return $type === 'lab' ? 'id' : 'lab_id';
    }

    /**
     * The permanent number of a record that is identified by its own contents, or null.
     *
     * @param  array<string, mixed>  $values  raw column values; refs already as permanent numbers
     */
    public static function naturalId(string $type, array $values): ?string
    {
        if ($type === 'lab') {
            return Uuid::uuid5(Uuid::NAMESPACE_OID, 'lab')->toString();
        }
        $columns = self::ALL[$type]['natural'] ?? null;
        if (! $columns) {
            return null;
        }
        $parts = [$type];
        foreach ($columns as $column) {
            $value = $values[$column] ?? null;
            if ($value === null) {
                return null;
            }
            $parts[] = is_bool($value) ? (string) (int) $value : (string) $value;
        }

        return Uuid::uuid5(Uuid::NAMESPACE_OID, implode('|', $parts))->toString();
    }
}
