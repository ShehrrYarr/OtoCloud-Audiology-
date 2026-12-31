<?php

use App\Support\Demo\DemoLab;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('demo:reset', function (DemoLab $demo) {
    $lab = $demo->rebuild();
    $this->info("Demo lab rebuilt: {$lab->name} ({$lab->code}), {$lab->patients()->withoutGlobalScopes()->count()} patients.");
})->purpose('Wipe and re-seed the shared demo lab');

Schedule::command('demo:reset')->timezone(config('otocloud.timezone'))->dailyAt('03:00')->withoutOverlapping();
