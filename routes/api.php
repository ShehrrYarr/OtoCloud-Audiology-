<?php

use App\Http\Controllers\HelperController;
use App\Http\Middleware\AuthenticateHelper;
use Illuminate\Support\Facades\Route;

/*
| The OtoCloud Helper (Windows app that reads the Sentiero). No cookies or sessions:
| every request carries the lab's connection code.
*/
Route::middleware(['throttle:60,1', AuthenticateHelper::class])->prefix('helper')->name('helper.')->group(function () {
    Route::get('/', [HelperController::class, 'show'])->name('show');
    Route::post('/tests', [HelperController::class, 'store'])->name('tests');
});
