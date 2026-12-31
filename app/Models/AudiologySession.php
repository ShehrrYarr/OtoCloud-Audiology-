<?php

namespace App\Models;

use App\Enums\SessionStatus;
use App\Support\ClinicClock;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AudiologySession extends Model
{
    use BelongsToLab, HasFactory;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['protocol_name' => 'Diagnostic Suite', 'status' => 'draft'];

    protected $fillable = [
        'lab_id', 'patient_id', 'examiner_name', 'protocol_name', 'session_datetime', 'comments',
        'diagnosis', 'recommendations', 'report_json', 'counseling_overlays_json', 'status',
    ];

    protected function casts(): array
    {
        return [
            'session_datetime' => 'datetime',
            'counseling_overlays_json' => 'array',
            'report_json' => 'array',
            'status' => SessionStatus::class,
        ];
    }

    protected static function booted(): void
    {
        // Keep patients.last_session_at (used to sort client lists) in step.
        static::saved(function (AudiologySession $session) {
            if ($session->wasRecentlyCreated || $session->wasChanged('session_datetime')) {
                Patient::refreshLastSessionAt($session->patient_id);
            }
        });
        static::deleted(fn (AudiologySession $session) => Patient::refreshLastSessionAt($session->patient_id));
    }

    /** Patient's age in whole years on the day of the test. */
    public function patientAge(): ?int
    {
        $born = $this->patient?->birth_date;

        return $born ? (int) $born->diffInYears($this->session_datetime ?? ClinicClock::now()) : null;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function audiogramPoints(): HasMany
    {
        return $this->hasMany(AudiogramPoint::class);
    }

    public function tympanometryRecords(): HasMany
    {
        return $this->hasMany(TympanometryRecord::class);
    }

    public function acousticReflexes(): HasMany
    {
        return $this->hasMany(AcousticReflex::class);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(DiagnosticModuleData::class);
    }

    /** ABR and TEOAE measurements received from the Sentiero. */
    public function deviceTests(): HasMany
    {
        return $this->hasMany(DeviceTest::class);
    }
}
