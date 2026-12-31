<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->actingAs($this->adminOf($this->lab));
});

it('updates clinic details and report defaults', function () {
    Volt::test('pages.lab.settings')
        ->set('name', 'Audiology Center Bahawalpur')
        ->set('phone', '062-2881234')
        ->set('email', 'Info@ACB.PK')
        ->set('signatory_name', 'Dr. Haseeb')
        ->set('signatory_title', 'Clinical Audiologist')
        ->set('default_template', 'combined')
        ->set('categories', "Adult\nPaediatric\n\nAdult\nTinnitus")
        ->call('save')
        ->assertHasNoErrors();

    $lab = $this->lab->fresh();
    expect($lab->name)->toBe('Audiology Center Bahawalpur')
        ->and($lab->email)->toBe('info@acb.pk')
        ->and($lab->setting('reports.signatory_name'))->toBe('Dr. Haseeb')
        ->and($lab->setting('reports.default_template'))->toBe('combined')
        ->and($lab->setting('client_categories'))->toBe(['Adult', 'Paediatric', 'Tinnitus'])
        ->and($lab->code)->toBe('HLC');
});

it('defaults to the clinic degrees and saves another lab-wide', function () {
    $page = Volt::test('pages.lab.settings')->assertSet('hearing_scale', 'clinic')->assertSee('British Society of Audiology (2018)');

    $page->set('hearing_scale', 'asha')->call('save')->assertHasNoErrors();
    expect($this->lab->fresh()->setting('audiogram.hearing_scale'))->toBe('asha');

    $page->set('hearing_scale', 'nhs')->call('save')->assertHasErrors('hearing_scale');
});

it('moves labs and people from BSA to the clinic degrees and leaves WHO and ASHA alone', function () {
    $migration = require database_path('migrations/2026_12_31_000200_use_clinic_hearing_scale.php');
    $this->lab->update(['settings_json' => ['audiogram' => ['hearing_scale' => 'bsa'], 'categories' => ['One']]]);
    auth()->user()->forceFill(['hearing_scale' => 'asha'])->save();
    $migration->up();
    expect($this->lab->fresh()->settings_json)->toBe(['audiogram' => ['hearing_scale' => 'clinic'], 'categories' => ['One']])
        ->and(auth()->user()->fresh()->hearing_scale)->toBe('asha');
    $migration->down();
    expect($this->lab->fresh()->setting('audiogram.hearing_scale'))->toBe('bsa');
});

it('rejects an unknown default template', function () {
    Volt::test('pages.lab.settings')->set('default_template', '999')->call('save')->assertHasErrors('default_template');
});

it('uploads and removes the logo, signature and stamp', function () {
    Storage::fake('lab_files');

    $page = Volt::test('pages.lab.settings')
        ->set('logo', UploadedFile::fake()->image('logo.png'))
        ->set('signature', UploadedFile::fake()->image('sig.png'))
        ->set('stamp', UploadedFile::fake()->image('stamp.png'))
        ->assertHasNoErrors();

    $lab = $this->lab->fresh();
    Storage::disk('lab_files')->assertExists([$lab->logo_path, $lab->signature_path, $lab->setting('reports.stamp_path')]);

    $page->call('removeImage', 'stamp');
    Storage::disk('lab_files')->assertMissing($lab->setting('reports.stamp_path'));
    expect($this->lab->fresh()->setting('reports.stamp_path'))->toBeNull();
});

it('refuses a non-image logo', function () {
    Storage::fake('lab_files');

    Volt::test('pages.lab.settings')->set('logo', UploadedFile::fake()->create('logo.exe', 5))->assertHasErrors('logo');
});
