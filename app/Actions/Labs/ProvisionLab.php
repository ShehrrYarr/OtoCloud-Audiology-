<?php

namespace App\Actions\Labs;

use App\Enums\Role;
use App\Exceptions\SingleLabAdminViolation;
use App\Models\Lab;
use App\Models\User;
use App\Reports\HistoryChecks;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a lab (tenant) together with its one and only lab admin account.
 */
class ProvisionLab
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $labData  name, code, phone, email, address, city, plan_id, ...
     * @param  array{name: string, email: string, password: string, phone?: string|null}  $adminData
     */
    public function handle(array $labData, array $adminData, bool $demo = false): Lab
    {
        return DB::transaction(function () use ($labData, $adminData, $demo) {
            $lab = Lab::create([
                ...$labData,
                'code' => Str::upper($labData['code']),
                'slug' => $labData['slug'] ?? $this->uniqueSlug($labData['name']),
                'is_demo' => $demo,
                // Its own copy: the lab changes these in Lab settings, History checks.
                'settings_json' => [HistoryChecks::SETTING => HistoryChecks::defaults(), ...$labData['settings_json'] ?? []],
            ]);

            $this->createAdmin($lab, $adminData, $demo);

            $this->audit->log('lab.created', $lab, "Lab {$lab->name} provisioned", labId: $lab->id);

            return $lab;
        });
    }

    /**
     * @param  array{name: string, email: string, password: string, phone?: string|null}  $adminData
     */
    public function createAdmin(Lab $lab, array $adminData, bool $demo = false): User
    {
        SingleLabAdminViolation::assertSlotFree($lab->id);

        return User::create([
            'lab_id' => $lab->id,
            'name' => $adminData['name'],
            'email' => $adminData['email'],
            'phone' => $adminData['phone'] ?? null,
            'password' => $adminData['password'],
            'role' => Role::LabAdmin,
            'is_demo' => $demo,
            'email_verified_at' => now(),
        ]);
    }

    /** A free, non-reserved slug from the lab name (the shop's address: /{slug}). */
    public function uniqueSlug(string $name, ?int $ignoreLabId = null): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 55, ''), '-') ?: 'lab';
        if (in_array($base, Lab::RESERVED_SLUGS, true)) {
            $base .= '-lab';
        }
        $slug = $base;
        $i = 2;

        while (Lab::where('slug', $slug)->when($ignoreLabId, fn ($q) => $q->whereKeyNot($ignoreLabId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
