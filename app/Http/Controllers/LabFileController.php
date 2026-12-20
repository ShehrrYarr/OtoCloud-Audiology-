<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Portal\PortalAccess;
use App\Support\LabFiles;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a lab's uploaded files to the people allowed to see them:
 *  - the super admin: any lab
 *  - a lab admin: their own lab
 *  - a customer: their own picture, images from their finalised sessions, and the lab's branding
 * Anything else is a 404, so file names can't be probed.
 */
class LabFileController extends Controller
{
    public function __invoke(Request $request, string $path): Response
    {
        $parsed = LabFiles::parse($path);
        abort_unless($parsed, 404);
        [$labId, $inside] = $parsed;

        $user = $request->user();
        $allowed = match ($user->role) {
            Role::SuperAdmin => true,
            Role::LabAdmin => $user->lab_id === $labId,
            Role::Customer => $user->lab_id === $labId && $this->customerMay($path, $inside),
        };
        abort_unless($allowed && LabFiles::disk()->exists($path), 404);

        return LabFiles::disk()->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function customerMay(string $path, string $inside): bool
    {
        if (str_starts_with($inside, 'branding/')) {
            return true;
        }

        $patient = PortalAccess::patient();
        if ($patient->picture_path === $path) {
            return true;
        }

        if (preg_match('#^sessions/(\d+)/#', $inside, $m)) {
            return PortalAccess::sessions($patient)->whereKey((int) $m[1])->exists();
        }

        return false;
    }
}
