<?php

namespace App\Models;

use App\Enums\Role;
use App\Offline\Laptop;
use App\Offline\OfflineTooLong;
use App\Support\ClinicClock;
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

    /**
     * Each shop lives at /{slug}. These first path segments belong to the platform itself,
     * so no shop may use them.
     */
    public const RESERVED_SLUGS = [
        'superadmin', 'login', 'logout', 'portal', 'demo', 'files', 'livewire', 'up', 'build',
        'storage', 'assets', 'images', 'dev', 'forgot-password', 'reset-password', 'impersonation',
        'favicon', 'robots', 'api', 'admin', 'ops', 'lab', 'oca', 'pin', 'setup', 'offline', 'www', 'mail', 'help', 'support',
    ];

    /** Lowercase words joined by single hyphens, e.g. audiology-center-bahawalpur. */
    public const SLUG_FORMAT = '[a-z0-9]+(?:-[a-z0-9]+)*';

    /** Route constraint for {lab}: a slug that isn't reserved. */
    public static function slugRoutePattern(): string
    {
        $reserved = implode('|', array_map('preg_quote', self::RESERVED_SLUGS));

        return '(?!(?:'.$reserved.')(?:/|$))'.self::SLUG_FORMAT;
    }

    public static function isUsableSlug(string $slug): bool
    {
        return preg_match('/^'.self::SLUG_FORMAT.'$/', $slug) === 1
            && strlen($slug) <= 60
            && ! in_array($slug, self::RESERVED_SLUGS, true);
    }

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

    /** The last day is included. Days change at midnight in Pakistan, not in UTC. */
    public function subscriptionEnded(): bool
    {
        return $this->subscription_ends_at !== null
            && $this->subscription_ends_at->toDateString() < (Laptop::is() ? Laptop::today() : ClinicClock::today());
    }

    /** Why the lab's users cannot work right now (suspended, subscription ended, laptop offline for too long), or null. */
    public function accessProblem(): ?string
    {
        return match (true) {
            ! $this->is_active => 'Your lab account is suspended. Please contact the OtoCloud team.',
            $this->subscriptionEnded() => 'Your lab\'s OtoCloud subscription has ended. Please contact the OtoCloud team to renew it.',
            Laptop::isExpired() => OfflineTooLong::MESSAGE,
            default => null,
        };
    }

    public function hasAccess(): bool
    {
        return $this->accessProblem() === null;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings_json, $key, $default);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? \App\Support\LabFiles::url($this->logo_path) : null;
    }
}
