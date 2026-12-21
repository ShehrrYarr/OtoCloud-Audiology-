<?php

namespace App\Http\Controllers\Ops;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Lab;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Support access: the super admin signs in as a lab's admin and can return
 * at any time. Both ends are written to the audit log, and everything done
 * meanwhile carries the super admin as impersonator_id.
 */
class ImpersonationController extends Controller
{
    public function start(Request $request, Lab $lab, AuditLogger $audit): RedirectResponse
    {
        $superAdmin = $request->user();
        abort_unless($superAdmin->role === Role::SuperAdmin, 403);

        $admin = $lab->admin;
        if (! $admin) {
            return back()->with('status', 'This lab has no lab admin to sign in as.');
        }
        if ($problem = $lab->accessProblem()) {
            return back()->with('status', 'Cannot sign in to this lab: '.lcfirst($problem));
        }

        $audit->log('impersonation.started', $lab, "Super admin signed in as {$admin->name} ({$lab->name})", actor: $superAdmin, labId: $lab->id);

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();
        $request->session()->put(AuditLogger::IMPERSONATOR_SESSION_KEY, $superAdmin->id);

        return redirect()->to(\App\Support\ShopUrl::home($admin));
    }

    public function stop(Request $request, AuditLogger $audit): RedirectResponse
    {
        $superAdminId = $request->session()->pull(AuditLogger::IMPERSONATOR_SESSION_KEY);
        $superAdmin = $superAdminId ? User::find($superAdminId) : null;
        abort_unless($superAdmin?->role === Role::SuperAdmin, 403);

        $impersonated = $request->user();
        $audit->log('impersonation.stopped', $impersonated?->lab, "Super admin returned from {$impersonated?->name}", actor: $superAdmin, labId: $impersonated?->lab_id);

        Auth::guard('web')->login($superAdmin);
        $request->session()->regenerate();

        return redirect()->route('ops.labs');
    }
}
