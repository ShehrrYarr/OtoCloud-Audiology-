<?php

namespace App\Models;

use App\Support\DoctorNames;
use App\Support\Identifiers;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A doctor who refers clients to the lab. Each lab keeps its own list. */
class Doctor extends Model
{
    use BelongsToLab;

    /** Offered in the form; anything else can be typed under "Other". */
    public const SPECIALTIES = [
        'ENT specialist', 'Paediatrician', 'General physician', 'Neurologist',
        'Audiologist', 'Speech therapist', 'Neonatologist', 'Psychiatrist',
    ];

    protected $fillable = ['lab_id', 'name', 'specialty', 'hospital', 'city', 'phone', 'email', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Doctor $doctor) {
            $doctor->name = preg_replace('/\s+/u', ' ', trim($doctor->name));
            $doctor->search_key = DoctorNames::key($doctor->name);
            $doctor->email = $doctor->email ? mb_strtolower(trim($doctor->email)) : null;
            $doctor->phone = $doctor->phone ? Identifiers::normalizePhone($doctor->phone) : null;
        });
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class, 'referring_doctor_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Matches names ignoring titles, dots and case: "dr ahmed" finds "Dr. Ahmed Khan". */
    public function scopeSearch(Builder $query, string $term): void
    {
        foreach (explode(' ', DoctorNames::key($term)) as $word) {
            if ($word !== '') {
                $query->where(fn ($q) => $q->where('search_key', 'like', "%{$word}%")
                    ->orWhere('hospital', 'like', "%{$word}%")
                    ->orWhere('specialty', 'like', "%{$word}%"));
            }
        }
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    protected function phoneDisplay(): Attribute
    {
        return Attribute::get(fn () => Identifiers::formatPhone($this->phone));
    }

    /** "ENT specialist · Bahawal Victoria Hospital, Bahawalpur" */
    protected function details(): Attribute
    {
        return Attribute::get(fn () => collect([
            $this->specialty,
            collect([$this->hospital, $this->city])->filter()->implode(', '),
        ])->filter()->implode(' · '));
    }
}
