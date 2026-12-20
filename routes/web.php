<?php

use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Lab\ReportController;
use App\Http\Controllers\Ops\ImpersonationController;
use App\Http\Controllers\Portal\ReportController as PortalReportController;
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
    Volt::route('/extended-tests', 'pages.lab.suite-picker')->name('modules');
    Volt::route('/clients/{patient}/suite/{test}', 'pages.lab.suite')
        ->whereIn('test', ['aud', 'imp', ...array_keys(\App\Diagnostics\Catalog::GROUPS)])
        ->name('suite');

    // Reports
    Volt::route('/reports', 'pages.lab.reports')->name('reports');
    Volt::route('/report-designer', 'pages.lab.report-designer')->name('report-designer');
    Route::get('/reports/{session}/preview', [ReportController::class, 'preview'])->name('reports.preview');
    Route::get('/reports/{session}/pdf', [ReportController::class, 'pdf'])->middleware('throttle:30,1')->name('reports.pdf');

    Volt::route('/settings', 'pages.lab.settings')->name('settings');
});

/*
| Customer portal
*/
Route::middleware(['auth', 'role:customer', 'lab.active'])->prefix('portal')->name('portal.')->group(function () {
    Volt::route('/', 'pages.portal.dashboard')->name('dashboard');
    Volt::route('/results/{session?}', 'pages.portal.results')->name('results');
    Volt::route('/appointments', 'pages.portal.appointments')->name('appointments');
    Volt::route('/reports', 'pages.portal.reports')->name('reports');
    Route::get('/reports/{session}', [PortalReportController::class, 'preview'])->name('reports.preview');
    Route::get('/reports/{session}/pdf', [PortalReportController::class, 'pdf'])->middleware('throttle:10,1')->name('reports.pdf');
});

/*
| Super Admin (platform operations)
*/
Route::middleware(['auth', 'role:super_admin'])->prefix('ops')->name('ops.')->group(function () {
    Volt::route('/', 'pages.super-admin.dashboard')->name('dashboard');
    Volt::route('/labs', 'pages.super-admin.labs')->name('labs');
    Volt::route('/labs/{lab}', 'pages.super-admin.lab-detail')->name('labs.show');
    Volt::route('/plans', 'pages.super-admin.plans')->name('plans');
    Volt::route('/audit', 'pages.super-admin.audit')->name('audit');
    Route::post('/labs/{lab}/impersonate', [ImpersonationController::class, 'start'])->name('impersonate');
});

/*
| Uploaded lab files (private disk; LabFileController decides who may see each one)
*/
Route::get('/files/{path}', \App\Http\Controllers\LabFileController::class)
    ->where('path', 'labs/.+')
    ->middleware(['auth', 'lab.active'])
    ->name('lab-files.show');

Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');
