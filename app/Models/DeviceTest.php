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

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = [
        'patient_id' => null, 'audiology_session_id' => null, 'session_created' => false,
        'filed_by' => null, 'filed_at' => null, 'dismissed_at' => null,
    ];

    protected $fillable = [
        'lab_id', 'helper_connection_id', 'device_test_id', 'type', 'ear', 'tested_at',
        'patient_number', 'patient_name', 'patient_birth_date', 'payload_json',
        'patient_id', 'audiology_session_id', 'session_created', 'filed_by', 'filed_at', 'dismissed_at',
    ];

    protected function casts(): array
    {
        return [
            'tested_at' => 'datetime',
            'patient_birth_date' => 'date',
            'payload_json' => 'array',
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

    /** The Diagnostic Suite tab this test belongs to. */
    public function suiteTab(): string
    {
        return $this->type === 'teoae' ? 'oae' : 'abr';
    }
}
