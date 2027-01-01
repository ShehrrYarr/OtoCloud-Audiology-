<?php

namespace App\Http\Controllers\Lab;

use App\DeviceTests\HelperProgram;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The OtoCloud Helper for a clinic's computer. Not offered to the demo lab. */
class HelperProgramController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $program = HelperProgram::current();
        abort_if($request->user()->lab->is_demo || ! $program, 404);

        return response()->download($program->path(), 'OtoCloudHelper.exe');
    }
}
