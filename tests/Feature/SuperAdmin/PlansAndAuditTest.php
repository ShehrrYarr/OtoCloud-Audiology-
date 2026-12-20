<?php

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\StorageQuota;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->ops = User::factory()->superAdmin()->create(['name' => 'Ops Person']);
    $this->actingAs($this->ops);
});

it('creates, edits and deletes plans', function () {
    Volt::test('pages.super-admin.plans')
        ->call('create')
        ->set('name', 'Clinic')
        ->set('max_patients', '500')
        ->set('max_storage_mb', '')
        ->call('save')
        ->assertHasNoErrors();

    $plan = Plan::where('name', 'Clinic')->sole();
    expect($plan->max_patients)->toBe(500)->and($plan->max_storage_mb)->toBeNull()->and($plan->slug)->toBe('clinic');

    Volt::test('pages.super-admin.plans')->call('edit', $plan->id)->set('max_storage_mb', '2048')->set('is_active', false)->call('save');
    expect($plan->fresh())->max_storage_mb->toBe(2048)->is_active->toBeFalse();

    Volt::test('pages.super-admin.plans')->call('delete', $plan->id);
    expect(Plan::find($plan->id))->toBeNull();
});

it('keeps a plan that labs still use', function () {
    $plan = Plan::create(['name' => 'Used', 'slug' => 'used']);
    $this->createLab(['code' => 'HLC'])->update(['plan_id' => $plan->id]);

    Volt::test('pages.super-admin.plans')->call('delete', $plan->id)->assertDispatched('toast');
    expect(Plan::find($plan->id))->not->toBeNull();
});

it('enforces the plan storage limit on uploads', function () {
    Storage::fake('lab_files');
    $plan = Plan::create(['name' => 'Tiny', 'slug' => 'tiny', 'max_storage_mb' => 1]);
    $lab = $this->createLab(['code' => 'HLC']);
    $lab->update(['plan_id' => $plan->id]);
    Storage::disk('lab_files')->put("labs/{$lab->id}/branding/big.bin", str_repeat('x', 1024 * 1024 - 1000));

    $this->actingAs($this->adminOf($lab));
    Volt::test('pages.lab.settings')
        ->set('logo', UploadedFile::fake()->image('logo.png')->size(20))
        ->assertHasErrors('logo');

    Storage::disk('lab_files')->delete("labs/{$lab->id}/branding/big.bin");
    app(StorageQuota::class)->forget($lab);
    Volt::test('pages.lab.settings')->set('logo', UploadedFile::fake()->image('logo.png')->size(20))->assertHasNoErrors();
});

it('lists and filters the audit trail', function () {
    $lab = $this->createLab(['code' => 'HLC', 'name' => 'Hearing Lab']);
    AuditLog::create(['action' => 'patient.deleted', 'lab_id' => $lab->id, 'description' => 'Deleted Aswad Fatima']);
    AuditLog::create(['action' => 'plan.created', 'description' => 'Plan Gold created', 'user_id' => $this->ops->id]);

    Volt::test('pages.super-admin.audit')
        ->assertSee('Deleted Aswad Fatima')
        ->assertSee('Plan Gold created')
        ->set('labId', (string) $lab->id)
        ->assertSee('Deleted Aswad Fatima')
        ->assertDontSee('Plan Gold created')
        ->set('labId', 'platform')
        ->assertSee('Plan Gold created')
        ->assertDontSee('Deleted Aswad Fatima')
        ->call('clearFilters')
        ->set('search', 'Ops Person')
        ->assertSee('Plan Gold created')
        ->assertDontSee('Deleted Aswad Fatima')
        ->call('clearFilters')
        ->set('supportOnly', true)
        ->assertDontSee('Plan Gold created');
});

it('shows a lab\'s usage and activity', function () {
    $lab = $this->createLab(['code' => 'HLC', 'name' => 'Hearing Lab']);
    $this->createPatient($lab);
    $this->createPatient($lab);

    $this->get(route('ops.labs.show', $lab))
        ->assertOk()
        ->assertSee('Hearing Lab')
        ->assertSee('Lab Hearing Lab provisioned');
});
