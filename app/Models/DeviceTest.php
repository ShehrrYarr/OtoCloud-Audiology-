<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One finished ABR or TEOAE as measured by the Sentiero. The payload is described in helper-app/DATA-FORMAT.md. */
class DeviceTest extends Model
{
    use BelongsToLab;

    public const TYPES = ['abr' => 'ABR', 'quick_abr' => 'Quick ABR', 'teoae' => 'TEOAE'];

    public const RESULTS = ['pass' => 'Pass', 'refer' => 'Refer', 'incomplete' => 'Not completed'];

    /** Seen on the Sentiero's own screen. Other codes aren't understood. */
    private const RESULT_CODES = [13175 => 'pass', 30583 => 'refer'];

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = [
        'patient_id' => null, 'audiology_session_id' => null, 'session_created' => false,
        'filed_by' => null, 'filed_at' => null, 'dismissed_at' => null, 'review_json' => null,
    ];

    protected $fillable = [
        'lab_id', 'helper_connection_id', 'device_test_id', 'type', 'ear', 'tested_at',
        'patient_number', 'patient_name', 'patient_birth_date', 'payload_json', 'review_json',
        'patient_id', 'audiology_session_id', 'session_created', 'filed_by', 'filed_at', 'dismissed_at',
    ];

    protected function casts(): array
    {
        return [
            'tested_at' => 'datetime',
            'patient_birth_date' => 'date',
            'payload_json' => 'array',
            'review_json' => 'array',
            'session_created' => 'boolean',
            'filed_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('patient_id')->whereNull('dismissed_at');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AudiologySession::class, 'audiology_session_id');
    }

    public function label(): string
    {
        return self::TYPES[$this->type].' '.$this->ear;
    }

    /** The review a test starts with: marks, removed curves and heights that someone already changed in the helper. */
    public function sentReview(): ?array
    {
        $traces = [];
        foreach ($this->payload_json['moved_marks'] ?? [] as $mark) {
            $traces[$mark['trace']]['marks'][$mark['wave']] = $mark['ms'];
        }

        $view = $this->payload_json['curve_view'] ?? ['height' => 1, 'traces' => []];
        foreach ($view['traces'] as $curve) {
            if ($curve['removed']) {
                $traces[$curve['trace']]['hidden'] = true;
            }
            if ($curve['height'] != 1) {
                $traces[$curve['trace']]['height'] = $curve['height'];
            }
        }

        return array_filter(['traces' => $traces, 'zoom' => $view['height'] == 1 ? null : $view['height']]) ?: null;
    }

    /** What the device itself decided, as far as its code is understood. */
    public function deviceResult(): ?string
    {
        return self::RESULT_CODES[$this->payload_json['result_code'] ?? null] ?? null;
    }

    /** pass, refer or incomplete. Only a Pass counts by itself; the rest is chosen by the audiologist. */
    public function result(): ?string
    {
        return $this->review_json['result'] ?? ($this->deviceResult() === 'pass' ? 'pass' : null);
    }

    /** "Sentiero Advanced #1234567" */
    public function deviceLabel(): string
    {
        $device = $this->payload_json['device'] ?? [];

        return trim(($device['model'] ?? '').(isset($device['serial']) ? ' #'.$device['serial'] : ''));
    }

    /** The Diagnostic Suite tab this test belongs to. */
    public function suiteTab(): string
    {
        return $this->type === 'teoae' ? 'oae' : 'abr';
    }
}
