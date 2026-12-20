<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/** The tenant. */
class Lab extends Model
{
    use HasFactory;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['is_active' => true, 'is_demo' => false];

    protected $fillable = [
        'plan_id', 'name', 'slug', 'code', 'phone', 'email', 'address', 'city',
        'logo_path', 'signature_path', 'is_active', 'is_demo', 'subscription_ends_at', 'settings_json',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
            'subscription_ends_at' => 'date',
            'settings_json' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // users.lab_id cannot cascade (see users migration), so remove the lab's accounts here;
        // every other lab-owned table cascades at the database level.
        static::deleting(function (Lab $lab) {
            Patient::withoutGlobalScopes()->where('lab_id', $lab->id)->update(['user_id' => null]);
            User::where('lab_id', $lab->id)->delete();
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function admin(): HasOne
    {
        return $this->hasOne(User::class)->where('role', Role::LabAdmin->value);
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    public function audiologySessions(): HasMany
    {
        return $this->hasMany(AudiologySession::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings_json, $key, $default);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
