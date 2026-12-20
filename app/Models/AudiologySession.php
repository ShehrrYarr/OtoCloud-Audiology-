<?php

namespace App\Models;

use App\Enums\SessionStatus;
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
        'diagnosis', 'recommendations', 'counseling_overlays_json', 'status',
    ];

    protected function casts(): array
    {
        return [
            'session_datetime' => 'datetime',
            'counseling_overlays_json' => 'array',
            'status' => SessionStatus::class,
        ];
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
}
