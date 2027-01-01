<?php

namespace App\Http\Controllers;

use App\DeviceTests\DeviceTestInbox;
use App\DeviceTests\DeviceTestRules;
use App\DeviceTests\HelperProgram;
use App\Offline\Laptop;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The requests the OtoCloud Helper makes. Answers never contain client data. */
class HelperController extends Controller
{
    /** Is this connection code good, and whose is it? */
    public function show(Request $request): JsonResponse
    {
        // moved_marks, curve_view: the helper sends what was changed there only where it is stored and drawn.
        return response()->json(['lab' => $request->attributes->get('helper')->lab->name, 'moved_marks' => true, 'curve_view' => true,
            // The helper prefers the website and uses the laptop only without internet.
            ...(Laptop::is() ? ['place' => 'laptop'] : ['place' => 'website', 'program' => HelperProgram::current()?->offer()])]);
    }

    /** The newest Helper, which updates itself with it. Only on the website. */
    public function program(): Response
    {
        $program = HelperProgram::current() ?? abort(404);

        return response()->download($program->path(), 'OtoCloudHelper.exe');
    }

    /** Takes a few tests and says for each: filed, waiting, already (known) or refused. */
    public function store(Request $request, DeviceTestInbox $inbox, AuditLogger $audit): JsonResponse
    {
        $request->validate(['tests' => ['required', 'array', 'list', 'max:10']]);
        $connection = $request->attributes->get('helper');

        $results = [];
        foreach ($request->input('tests') as $test) {
            $checked = DeviceTestRules::check($test);
            $results[] = $checked ? $inbox->receive($connection, $checked) : 'refused';
        }

        $counts = array_count_values($results);
        $audit->log('device_test.received', $connection, 'Received from '.$connection->name.': '
            .collect($counts)->map(fn ($n, $result) => "{$n} {$result}")->implode(', '), $counts);

        return response()->json(['results' => $results]);
    }
}
