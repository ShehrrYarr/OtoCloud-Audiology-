<?php

use App\Actions\Labs\ProvisionLab;
use App\Enums\Role;
use App\Exceptions\SingleLabAdminViolation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('provisions a lab with exactly one lab admin', function () {
    $lab = $this->createLab(['code' => 'HLC']);

    expect($lab->users()->where('role', Role::LabAdmin->value)->count())->toBe(1)
        ->and($this->adminOf($lab)->email)->toBe('hlc.admin@example.test');
});

it('refuses a second lab admin through the service layer', function () {
    $lab = $this->createLab();

    app(ProvisionLab::class)->createAdmin($lab, [
        'name' => 'Second Admin', 'email' => 'second@example.test', 'password' => 'Secret#123',
    ]);
})->throws(SingleLabAdminViolation::class);

it('refuses a second lab admin through the model', function () {
    $lab = $this->createLab();

    User::create([
        'lab_id' => $lab->id, 'name' => 'Sneaky', 'email' => 'sneaky@example.test',
        'password' => 'Secret#123', 'role' => Role::LabAdmin,
    ]);
})->throws(SingleLabAdminViolation::class);

it('refuses promoting a customer to lab admin when the lab already has one', function () {
    $lab = $this->createLab();
    $customer = $this->createCustomer($lab);

    $customer->update(['role' => Role::LabAdmin]);
})->throws(SingleLabAdminViolation::class);

it('enforces the rule at the database level even when the app layer is bypassed', function () {
    $lab = $this->createLab();

    DB::table('users')->insert([
        'lab_id' => $lab->id, 'name' => 'Raw insert', 'email' => 'raw@example.test',
        'password' => Hash::make('x'), 'role' => Role::LabAdmin->value,
        'created_at' => now(), 'updated_at' => now(),
    ]);
})->throws(QueryException::class);

it('allows one lab admin in each of several labs', function () {
    $this->createLab(['code' => 'AAA']);
    $this->createLab(['code' => 'BBB']);

    expect(User::where('role', Role::LabAdmin->value)->count())->toBe(2);
});

it('allows many customers in a lab', function () {
    $lab = $this->createLab();
    $this->createCustomer($lab);
    $this->createCustomer($lab);

    expect($lab->users()->where('role', Role::Customer->value)->count())->toBe(2);
});

it('keeps staff emails unique across labs', function () {
    $this->createLab(['code' => 'AAA', 'admin_email' => 'same@example.test']);
    $this->createLab(['code' => 'BBB', 'admin_email' => 'same@example.test']);
})->throws(QueryException::class);
