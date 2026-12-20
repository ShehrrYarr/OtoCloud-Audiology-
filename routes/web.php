<?php

use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\LogoutController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
| Public
*/
Volt::route('/', 'pages.landing')->name('home');

Route::post('/demo/{role}', DemoLoginController::class)
    ->middleware('throttle:20,1')
    ->name('demo.login');

/*
| Sign-in screens. The super admin console (/ops/login) is never linked from public pages.
*/
Route::middleware('guest')->group(function () {
    Volt::route('/login', 'pages.auth.lab-login')->name('login');
    Volt::route('/forgot-password', 'pages.auth.forgot-password')->name('password.request');
    Volt::route('/reset-password/{token}', 'pages.auth.reset-password')->name('password.reset');

    Volt::route('/portal/login', 'pages.auth.portal-login')->name('portal.login');
    Volt::route('/portal/choose-lab', 'pages.auth.choose-lab')->name('portal.choose-lab');

    Volt::route('/ops/login', 'pages.auth.ops-login')->name('ops.login');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

/*
| Lab Admin workspace
*/
Route::middleware(['auth', 'role:lab_admin', 'lab.active'])->prefix('lab')->name('lab.')->group(function () {
    Volt::route('/', 'pages.lab.dashboard')->name('dashboard');
    Volt::route('/clients', 'pages.lab.clients')->name('clients');
    Volt::route('/appointments', 'pages.lab.appointments')->name('appointments');

    // Diagnostic Suite (manual AUD / IMP entry)
    Volt::route('/audiometry', 'pages.lab.suite-picker')->name('audiometry');
    Volt::route('/tympanometry', 'pages.lab.suite-picker')->name('tympanometry');
    Volt::route('/clients/{patient}/suite/{test}', 'pages.lab.suite')
        ->whereIn('test', ['aud', 'imp'])
        ->name('suite');
});

/*
| Customer portal
*/
Route::middleware(['auth', 'role:customer', 'lab.active'])->prefix('portal')->name('portal.')->group(function () {
    Volt::route('/', 'pages.portal.dashboard')->name('dashboard');
});

/*
| Super Admin (platform operations)
*/
Route::middleware(['auth', 'role:super_admin'])->prefix('ops')->name('ops.')->group(function () {
    Volt::route('/', 'pages.super-admin.dashboard')->name('dashboard');
});
