<?php

namespace App\Models;

use App\Enums\Gender;
use App\Support\ClinicClock;
use App\Support\Identifiers;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Patient extends Model
{
    use BelongsToLab, HasFactory;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['with_schedule_today' => false];

    protected $fillable = [
        'lab_id', 'user_id', 'person_id', 'previous_ids', 'first_name', 'last_name', 'initials', 'birth_date', 'gender',
        'picture_path', 'phone', 'mobile', 'fax', 'email', 'cnic', 'address', 'address2', 'zipcode',
        'city', 'country', 'state', 'county', 'category_1', 'category_2', 'with_schedule_today',
        'referring_doctor_id',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'gender' => Gender::class,
            'with_schedule_today' => 'boolean',
            'last_session_at' => 'datetime',
            'referred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Patient $patient) {
            $patient->email = $patient->email ? mb_strtolower(trim($patient->email)) : null;
            $patient->cnic = $patient->cnic ? Identifiers::normalizeCnic($patient->cnic) : null;
            $patient->mobile = $patient->mobile ? Identifiers::normalizePhone($patient->mobile) : null;
            $patient->phone = $patient->phone ? Identifiers::normalizePhone($patient->phone) : null;
            $patient->fax = $patient->fax ? Identifiers::normalizePhone($patient->fax) : null;

            if ($patient->isDirty('referring_doctor_id')) {
                $doctorId = $patient->referring_doctor_id;
                // Only one of this lab's own doctors can be the referrer.
                if ($doctorId && ! Doctor::withoutGlobalScopes()->whereKey($doctorId)->where('lab_id', $patient->lab_id ?? app(\App\Tenancy\TenantContext::class)->id())->exists()) {
                    throw new \App\Tenancy\TenantViolation('The referring doctor belongs to another lab.');
                }
                $patient->referred_at = $doctorId ? now() : null;
            }
        });
    }

    /**
     * Recompute the stored latest-session date (all clients, or one). Maintained by
     * AudiologySession on save/delete; bulk imports call this afterwards.
     */
    public static function refreshLastSessionAt(?int $patientId = null): void
    {
        \Illuminate\Support\Facades\DB::table('patients')
            ->when($patientId, fn ($q) => $q->where('id', $patientId))
            ->update(['last_session_at' => \Illuminate\Support\Facades\DB::raw(
                '(select max(session_datetime) from audiology_sessions where audiology_sessions.patient_id = patients.id)'
            )]);
    }

    /** @return list<string> Person IDs of clients that were joined into this one */
    public function previousIds(): array
    {
        return array_values(array_filter(explode(',', (string) $this->previous_ids)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Archived doctors still show on the clients they referred. */
    public function referringDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'referring_doctor_id');
    }

    public function journals(): HasMany
    {
        return $this->hasMany(PatientJournal::class);
    }

    public function audiologySessions(): HasMany
    {
        return $this->hasMany(AudiologySession::class);
    }

    public function tympanometryRecords(): HasMany
    {
        return $this->hasMany(TympanometryRecord::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    protected function cnicDisplay(): Attribute
    {
        return Attribute::get(fn () => Identifiers::formatCnic($this->cnic));
    }

    protected function mobileDisplay(): Attribute
    {
        return Attribute::get(fn () => Identifiers::formatPhone($this->mobile));
    }

    protected function phoneDisplay(): Attribute
    {
        return Attribute::get(fn () => Identifiers::formatPhone($this->phone));
    }

    public function age(): ?int
    {
        return $this->birth_date ? (int) $this->birth_date->diffInYears(ClinicClock::now()) : null;
    }

    public function pictureUrl(): ?string
    {
        return $this->picture_path ? \App\Support\LabFiles::url($this->picture_path) : null;
    }
}
