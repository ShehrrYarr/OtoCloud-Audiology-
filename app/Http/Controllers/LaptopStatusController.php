<?php

namespace App\Http\Controllers;

use App\Offline\Laptop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the sign at the top of every page on a laptop shows. Asked every few seconds. */
class LaptopStatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user(), 401);
        $waiting = Laptop::waiting();
        $error = Laptop::get('error');

        return response()->json([
            'waiting' => $waiting,
            'online' => $error === null,
            'problem' => $error !== null && $error['kind'] !== 'offline' ? $error['message'] : null,
            'last' => Laptop::lastContact()?->diffForHumans(),
            'days' => Laptop::daysWithoutContact(),
            'website' => $error === null && $waiting === 0 ? Laptop::website().'/'.Laptop::lab()->slug : null,
        ]);
    }
}
