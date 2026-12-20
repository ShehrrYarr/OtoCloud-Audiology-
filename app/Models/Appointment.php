<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\ServiceType;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Appointment extends Model
{
    use BelongsToLab, HasFactory;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['status' => 'pending', 'duration_minutes' => 30];

    protected $fillable = ['lab_id', 'patient_id', 'reference', 'service_type', 'scheduled_at', 'duration_minutes', 'status', 'notes'];

    protected function casts(): array
    {
        return [
            'service_type' => ServiceType::class,
            'status' => AppointmentStatus::class,
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Appointment $appointment) {
            $appointment->reference ??= static::newReference();
        });
    }

    public static function newReference(): string
    {
        do {
            $reference = 'APT-'.Str::upper(Str::random(6));
        } while (static::withoutGlobalScopes()->where('reference', $reference)->exists());

        return $reference;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
