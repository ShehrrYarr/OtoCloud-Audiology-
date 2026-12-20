<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * The lab whose data the current request (or job) may touch.
 *
 * Resolution order: an explicitly set lab (jobs, seeders, tests) wins;
 * otherwise the authenticated user's lab_id. Super admins and guests have
 * no lab, so tenant-scoped queries are not filtered for them; every lab
 * route is additionally guarded by role middleware and policies.
 */
class TenantContext
{
    private ?int $labId = null;

    private bool $explicit = false;

    public function id(): ?int
    {
        if ($this->explicit) {
            return $this->labId;
        }

        return Auth::user()?->lab_id;
    }

    public function set(?int $labId): void
    {
        $this->labId = $labId;
        $this->explicit = true;
    }

    public function clear(): void
    {
        $this->labId = null;
        $this->explicit = false;
    }

    /**
     * Run a callback as the given lab, restoring the previous context afterwards.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(?int $labId, Closure $callback): mixed
    {
        [$previousId, $previousExplicit] = [$this->labId, $this->explicit];
        $this->set($labId);

        try {
            return $callback();
        } finally {
            $this->labId = $previousId;
            $this->explicit = $previousExplicit;
        }
    }
}
