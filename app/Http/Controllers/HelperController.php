<?php

namespace App\Http\Controllers;

use App\DeviceTests\DeviceTestInbox;
use App\DeviceTests\DeviceTestRules;
use App\Offline\Laptop;
use App\Offline\OfflineTooLong;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The two requests the OtoCloud Helper makes. Answers never contain client data. */
class HelperController extends Controller
{
    /** Is this connection code good, and whose is it? */
    public function show(Request $request): JsonResponse
    {
        // moved_marks, curve_view: the helper sends what was changed there only where it is stored and drawn.
        return response()->json(['lab' => $request->attributes->get('helper')->lab->name, 'moved_marks' => true, 'curve_view' => true,
            // The helper prefers the website and uses the laptop only without internet.
            'place' => Laptop::is() ? 'laptop' : 'website']);
    }

    /** Takes a few tests and says for each: filed, waiting, already (known) or refused. */
    public function store(Request $request, DeviceTestInbox $inbox, AuditLogger $audit): JsonResponse
    {
        $request->validate(['tests' => ['required', 'array', 'list', 'max:10']]);
        $connection = $request->attributes->get('helper');
        // The helper knows 403 as "not allowed now" and shows the message.
        abort_if(Laptop::isExpired(), 403, OfflineTooLong::MESSAGE);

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
