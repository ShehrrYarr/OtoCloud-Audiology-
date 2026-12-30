<?php

namespace App\Http\Middleware;

use App\Models\HelperConnection;
use App\Models\OfflineClinic;
use App\Offline\Laptop;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a clinic's laptop in with its own key and limits the request to that clinic. A suspended
 * clinic may still sync, so that its laptop learns of it and nothing already entered is lost.
 */
class AuthenticateLaptop
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Laptop::is(), 404);

        if (! HelperConnection::isSafe($request)) {
            return response()->json(['message' => 'This site has no secure (https) connection, so nothing can be sent to it.'], 403);
        }
        $clinic = OfflineClinic::byToken($request->bearerToken());
        if (! $clinic || $clinic->lab->is_demo) {
            return response()->json(['message' => 'This laptop is not connected any more. Another laptop was set up for the clinic, or the clinic was removed.'], 401);
        }

        return $this->tenant->run($clinic->lab_id, function () use ($request, $next, $clinic) {
            $request->attributes->set('offline', $clinic);

            return $next($request);
        });
    }
}
