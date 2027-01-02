<?php

use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Lab\PatientListController;
use App\Http\Controllers\Lab\ReportController;
use App\Http\Controllers\Ops\ImpersonationController;
use App\Http\Controllers\Portal\ReportController as PortalReportController;
use App\Http\Controllers\ShopLogoController;
use App\Models\Lab;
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
| The shared sign-in pages are retired: every shop has its own at /{slug}.
*/
Route::view('/login', 'pages.use-your-lab-link')->name('login');
Route::view('/portal/login', 'pages.use-your-lab-link')->name('portal.login');

Route::middleware('guest')->group(function () {
    Volt::route('/reset-password/{token}', 'pages.auth.reset-password')->name('password.reset');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');
Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');

/*
| On a clinic's own laptop (App\Http\Middleware\LaptopOnly): set up once, then sign in with the PIN.
*/
Volt::route('/setup', 'pages.offline.setup')->name('laptop.setup');
Volt::route('/pin', 'pages.offline.pin')->name('laptop.pin');
Route::get('/offline/status', \App\Http\Controllers\LaptopStatusController::class)->name('laptop.status');

/*
| Super Admin (platform operations). Never linked from public pages.
*/
Route::prefix('superadmin')->name('ops.')->group(function () {
    Volt::route('/login', 'pages.auth.ops-login')->middleware('guest')->name('login');

    Route::middleware(['auth', 'role:super_admin'])->group(function () {
        Volt::route('/', 'pages.super-admin.dashboard')->name('dashboard');
        Volt::route('/labs', 'pages.super-admin.labs')->name('labs');
        Volt::route('/labs/{lab}', 'pages.super-admin.lab-detail')->name('labs.show');
        Volt::route('/plans', 'pages.super-admin.plans')->name('plans');
        Volt::route('/audit', 'pages.super-admin.audit')->name('audit');
        Route::post('/labs/{lab}/impersonate', [ImpersonationController::class, 'start'])->name('impersonate');
    });
});

/*
| Uploaded lab files (private disk; LabFileController decides who may see each one)
*/
Route::get('/files/{path}', \App\Http\Controllers\LabFileController::class)
    ->where('path', 'labs/.+')
    ->middleware(['auth', 'lab.active'])
    ->name('lab-files.show');

/*
| Shops: everything for one lab lives under /{slug}
*/
Route::prefix('{lab}')->where(['lab' => Lab::slugRoutePattern()])->middleware('shop')->group(function () {
    // Sign-in page (Patient / Lab admin tabs), branded with the shop's logo
    Volt::route('/', 'pages.auth.shop-login')->name('shop.login');
    Route::get('/logo', ShopLogoController::class)->name('shop.logo');
    Volt::route('/forgot-password', 'pages.auth.forgot-password')->middleware('guest')->name('password.request');

    // Lab Admin workspace
    Route::middleware(['auth', 'role:lab_admin', 'lab.active'])->name('lab.')->group(function () {
        Volt::route('/dashboard', 'pages.lab.dashboard')->name('dashboard');
        Volt::route('/clients', 'pages.lab.clients')->name('clients');
        Volt::route('/appointments', 'pages.lab.appointments')->name('appointments');

        // Diagnostic Suite (manual AUD / IMP entry)
        Volt::route('/audiometry', 'pages.lab.suite-picker')->name('audiometry');
        Volt::route('/tympanometry', 'pages.lab.suite-picker')->name('tympanometry');
        Volt::route('/extended-tests', 'pages.lab.suite-picker')->name('modules');
        Volt::route('/clients/{patient}/suite/{test}', 'pages.lab.suite')
            ->whereIn('test', ['aud', 'imp', ...array_keys(\App\Diagnostics\Catalog::GROUPS), 'report'])
            ->name('suite');

        // Reports
        Volt::route('/reports', 'pages.lab.reports')->name('reports');
        Volt::route('/report-designer', 'pages.lab.report-designer')->name('report-designer');
        Route::post('/reports/paper', [ReportController::class, 'paper'])->name('reports.paper');
        Route::get('/reports/{session}/preview', [ReportController::class, 'preview'])->name('reports.preview');
        Route::get('/reports/{session}/pdf', [ReportController::class, 'pdf'])->middleware('throttle:30,1')->name('reports.pdf');

        // Patients per month, with filters, on paper and as an Excel file
        Volt::route('/patient-list', 'pages.lab.patient-list')->name('patient-list');
        Route::get('/patient-list/print', [PatientListController::class, 'print'])->name('patient-list.print');
        Route::get('/patient-list/excel', [PatientListController::class, 'excel'])->middleware('throttle:20,1')->name('patient-list.excel');

        Volt::route('/settings', 'pages.lab.settings')->name('settings');
        Volt::route('/settings/header-footer', 'pages.lab.header-footer')->name('header-footer');
        Volt::route('/settings/doctors', 'pages.lab.doctors')->name('doctors');
        Volt::route('/settings/history-checks', 'pages.lab.history-checks')->name('history-checks');

        // Sentiero: tests sent by the OtoCloud Helper, and the computers that may send them
        Volt::route('/device-tests', 'pages.lab.device-tests')->name('device-tests');
        Volt::route('/settings/sentiero', 'pages.lab.helper-connections')->name('helper');
        Route::get('/settings/sentiero/helper', \App\Http\Controllers\Lab\HelperProgramController::class)->middleware('throttle:20,1')->name('helper.program');

        // Working without internet: PIN, the laptop and its installer, and what the sync found
        Volt::route('/settings/offline', 'pages.lab.offline')->name('offline');
        Route::get('/settings/offline/installer', \App\Http\Controllers\Lab\InstallerController::class)->middleware('throttle:20,1')->name('offline.installer');
        Volt::route('/possible-doubles', 'pages.lab.possible-doubles')->name('doubles');
    });

    // Patient portal
    Route::middleware(['auth', 'role:customer', 'lab.active'])->prefix('portal')->name('portal.')->group(function () {
        Volt::route('/', 'pages.portal.dashboard')->name('dashboard');
        Volt::route('/results/{session?}', 'pages.portal.results')->name('results');
        Volt::route('/appointments', 'pages.portal.appointments')->name('appointments');
        Volt::route('/reports', 'pages.portal.reports')->name('reports');
        Route::get('/reports/{session}', [PortalReportController::class, 'preview'])->name('reports.preview');
        Route::get('/reports/{session}/pdf', [PortalReportController::class, 'pdf'])->middleware('throttle:10,1')->name('reports.pdf');
    });
});
