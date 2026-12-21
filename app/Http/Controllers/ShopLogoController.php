<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveShop;
use App\Support\LabFiles;
use Symfony\Component\HttpFoundation\Response;

/**
 * A shop's logo for its public sign-in page. Only the logo: every other upload stays
 * behind the access-checked /files route.
 */
class ShopLogoController extends Controller
{
    public function __invoke(): Response
    {
        $lab = ResolveShop::current();
        $path = $lab?->logo_path;

        $owner = $path ? LabFiles::parse($path)[0] ?? null : null;
        abort_unless($owner !== null && $owner === $lab->id && LabFiles::disk()->exists($path), 404);

        return LabFiles::disk()->response($path, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
