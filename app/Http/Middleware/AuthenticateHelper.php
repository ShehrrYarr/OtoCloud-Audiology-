<?php

namespace App\Http\Middleware;

use App\Models\HelperConnection;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Signs the helper app in with its connection code and limits the request to that code's lab. */
class AuthenticateHelper
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! HelperConnection::isSafe($request)) {
            return response()->json(['message' => 'This site has no secure (https) connection, so tests cannot be sent to it.'], 403);
        }

        $connection = HelperConnection::findByToken($request->bearerToken());
        if (! $connection) {
            return response()->json(['message' => 'The connection code is not valid any more. Create a new one in OtoCloud under Lab settings, Sentiero.'], 401);
        }

        // Only for this request: the lab context is put back afterwards.
        return $this->tenant->run($connection->lab_id, function () use ($request, $next, $connection) {
            if ($problem = $connection->lab->accessProblem()) {
                // closed: the helper then stops showing tests as well, until the clinic is open again.
                return response()->json(['message' => $problem, 'closed' => true], 403);
            }

            $connection->update(['last_used_at' => now()]);
            $request->attributes->set('helper', $connection);

            return $next($request);
        });
    }
}
