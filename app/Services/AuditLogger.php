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
            'lab_id' => $labId ?? $subject?->getAttribute('lab_id') ?? $actor?->lab_id,
            'user_id' => $actor?->id,
            'impersonator_id' => app()->runningInConsole() ? null : session(self::IMPERSONATOR_SESSION_KEY),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $properties ?: null,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
        ]);
    }
}
