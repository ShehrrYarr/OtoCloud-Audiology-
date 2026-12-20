<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    public const IMPERSONATOR_SESSION_KEY = 'impersonator_id';

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(string $action, ?Model $subject = null, ?string $description = null, array $properties = [], ?User $actor = null, ?int $labId = null): AuditLog
    {
        $actor ??= Auth::user();

        return AuditLog::create([
            'lab_id' => $labId ?? $this->labOf($subject) ?? $actor?->lab_id,
            'user_id' => $actor?->id,
            'impersonator_id' => Request::hasSession() ? Request::session()->get(self::IMPERSONATOR_SESSION_KEY) : null,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $properties ?: null,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
        ]);
    }

    /** The lab a subject belongs to: the lab itself, or its lab_id column (strict models throw on missing attributes). */
    private function labOf(?Model $subject): ?int
    {
        return match (true) {
            $subject instanceof \App\Models\Lab => $subject->getKey(),
            $subject !== null && array_key_exists('lab_id', $subject->getAttributes()) => $subject->getAttribute('lab_id'),
            default => null,
        };
    }
}
