<?php

namespace App\Models;

use App\Enums\Role;
use App\Exceptions\SingleLabAdminViolation;
use App\Support\Identifiers;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Not tenant-scoped: authentication resolves users before any lab is known,
 * and the tenant context itself is derived from the authenticated user.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['is_demo' => false];

    protected $fillable = [
        'lab_id',
        'name',
        'email',
        'phone',
        'cnic',
        'password',
        'role',
        'is_demo',
        'email_verified_at',
        'last_login_at',
        'hearing_scale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_demo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            $user->email = $user->email ? mb_strtolower(trim($user->email)) : null;
            $user->phone = $user->phone ? Identifiers::normalizePhone($user->phone) : null;
            $user->cnic = $user->cnic ? Identifiers::normalizeCnic($user->cnic) : null;

            if ($user->role !== Role::SuperAdmin && $user->lab_id === null) {
                throw new \InvalidArgumentException('Lab admins and customers must belong to a lab.');
            }

            if ($user->role === Role::LabAdmin) {
                SingleLabAdminViolation::assertSlotFree($user->lab_id, $user->exists ? $user->id : null);
            }
        });
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    /** The patient record a customer account gives access to. */
    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class)->withoutGlobalScopes();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    public function isLabAdmin(): bool
    {
        return $this->role === Role::LabAdmin;
    }

    public function isCustomer(): bool
    {
        return $this->role === Role::Customer;
    }

    public function homeRoute(): string
    {
        return $this->role->homeRoute();
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
