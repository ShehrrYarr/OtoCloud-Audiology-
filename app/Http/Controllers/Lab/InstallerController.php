<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Offline\Laptop;
use App\Offline\Package;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The setup program for a clinic's laptop. Not offered to the demo lab. */
class InstallerController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $package = Package::current();
        abort_if(Laptop::is() || $request->user()->lab->is_demo || ! $package, 404);

        return response()->download($package->installerPath(), 'OtoCloud-Setup.exe');
    }
}
