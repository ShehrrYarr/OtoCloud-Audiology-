<?php

namespace App\Models;

use App\Audiology\Jerger;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TympanometryRecord extends Model
{
    use BelongsToLab, HasFactory;

    public const PROBE_TONES = [226, 678, 1000];

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['probe_hz' => 226];

    protected $fillable = [
        'lab_id', 'audiology_session_id', 'patient_id', 'probe_hz', 'ear', 'volume_ml', 'pressure_dapa',
        'compliance_ml', 'gradient_dapa', 'jerger_type', 'curve_points_json', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'probe_hz' => 'integer',
            'volume_ml' => 'decimal:2',
            'pressure_dapa' => 'integer',
            'compliance_ml' => 'decimal:2',
            'gradient_dapa' => 'integer',
            'curve_points_json' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    /** The type the clinician picked, else the suggested one. $ageYears: on the day of the test. */
    public function type(?int $ageYears): ?string
    {
        return $this->jerger_type ?: $this->suggestedType($ageYears);
    }

    public function suggestedType(?int $ageYears): ?string
    {
        return Jerger::classify($this->pressure_dapa, $this->compliance_ml !== null ? (float) $this->compliance_ml : null, $ageYears, (int) $this->probe_hz);
    }

    /** The clinic's text for a type (this record's own by default). $ageYears: on the day of the test. */
    public function typeText(?int $ageYears, ?string $type = null): ?string
    {
        $type ??= $this->type($ageYears);

        return $type ? Jerger::describe($type, $this->volume_ml !== null ? (float) $this->volume_ml : null, $ageYears, (int) $this->probe_hz,
            $this->pressure_dapa, $this->compliance_ml !== null ? (float) $this->compliance_ml : null) : null;
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AudiologySession::class, 'audiology_session_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
