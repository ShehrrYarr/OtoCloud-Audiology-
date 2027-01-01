<?php

use App\Http\Controllers\HelperController;
use App\Http\Controllers\OfflineSyncController;
use App\Http\Middleware\AuthenticateHelper;
use App\Http\Middleware\AuthenticateLaptop;
use Illuminate\Support\Facades\Route;

/*
| The OtoCloud Helper (Windows app that reads the Sentiero). No cookies or sessions:
| every request carries the lab's connection code.
*/
Route::middleware(['throttle:60,1', AuthenticateHelper::class])->prefix('helper')->name('helper.')->group(function () {
    Route::get('/', [HelperController::class, 'show'])->name('show');
    Route::post('/tests', [HelperController::class, 'store'])->name('tests');
    Route::get('/program', [HelperController::class, 'program'])->name('program');
});

/*
| Clinic laptops that work without internet (app/Offline): the website's side of the sync.
*/
Route::prefix('offline')->name('offline.')->group(function () {
    Route::post('/setup', [OfflineSyncController::class, 'setup'])->middleware('throttle:10,1')->name('setup');

    Route::middleware(['throttle:600,1', AuthenticateLaptop::class])->group(function () {
        Route::get('/status', [OfflineSyncController::class, 'status'])->name('status');
        Route::post('/push', [OfflineSyncController::class, 'push'])->name('push');
        Route::get('/pull', [OfflineSyncController::class, 'pull'])->name('pull');
        Route::post('/done', [OfflineSyncController::class, 'done'])->name('done');
        Route::post('/leave', [OfflineSyncController::class, 'leave'])->name('leave');
        Route::post('/files/missing', [OfflineSyncController::class, 'missingFiles'])->name('files.missing');
        Route::post('/files', [OfflineSyncController::class, 'takeFile'])->name('files.take');
        Route::get('/files/{path}', [OfflineSyncController::class, 'sendFile'])->where('path', 'labs/.+')->name('files.send');
        Route::get('/package', [OfflineSyncController::class, 'package'])->name('package');
    });
});
