<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request a short reference. It is added to every log line, returned as
 * X-Request-Id, and shown on the error page, so a clinic can quote it to support and
 * the matching log entry is one search away.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get('X-Request-Id');
        $ref = preg_match('/^[A-Za-z0-9-]{6,64}$/', $incoming) ? $incoming : Str::upper(Str::random(10));

        Context::add('ref', $ref);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $ref);

        return $response;
    }

    /** The current request's reference (null outside HTTP). */
    public static function current(): ?string
    {
        return Context::get('ref');
    }
}
