<?php

use App\Actions\Auth\AuthenticateStaff;
use App\Enums\Role;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

/* Unlinked on purpose: the platform console is reached only by typing /superadmin/login. */
new
#[Layout('layouts.auth', ['heading' => 'Platform operations', 'subheading' => 'Restricted area.', 'bannerTitle' => 'OtoCloud operations', 'bannerText' => 'Manage labs, plans and the audit trail.'])]
#[Title('Operations sign in')]
class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public function login(AuthenticateStaff $authenticate): void
    {
        $this->validate();

        $user = $authenticate->handle($this->email, $this->password, Role::SuperAdmin);

        $this->redirectIntended(route($user->homeRoute()), navigate: true);
    }
}; ?>

<div>
    <form wire:submit="login" class="form-custom" novalidate>
        <div class="mb-5">
            <label class="form-label" for="email">Email</label>
            <input wire:model="email" type="email" id="email" class="form-control @error('email') is-invalid @enderror" autocomplete="username" autofocus>
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-5">
            <label class="form-label" for="password">Password</label>
            <div class="input-group has-validation">
                <input wire:model="password" type="password" id="password" class="form-control @error('password') is-invalid @enderror" autocomplete="current-password">
                <button type="button" class="input-group-text bg-transparent toggle-password" aria-label="Show password" aria-pressed="false"><i class="ri-eye-off-line text-muted"></i></button>
                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
        <button type="submit" class="btn btn-dark rounded-2 w-100" wire:loading.attr="disabled">Sign in</button>
    </form>
</div>
