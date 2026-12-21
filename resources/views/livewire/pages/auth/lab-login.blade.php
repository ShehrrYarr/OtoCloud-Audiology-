<?php

use App\Actions\Auth\AuthenticateStaff;
use App\Enums\Role;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new
#[Layout('layouts.auth', ['heading' => 'Lab Admin sign in', 'subheading' => 'Manage clients, audiograms, tympanometry and reports for your lab.'])]
#[Title('Lab Admin sign in')]
class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function login(AuthenticateStaff $authenticate): void
    {
        $this->validate();

        $user = $authenticate->handle($this->email, $this->password, Role::LabAdmin, $this->remember);

        $this->redirectIntended(route($user->homeRoute()), navigate: true);
    }
}; ?>

<div>
    <form wire:submit="login" class="form-custom" novalidate>
        <div class="mb-5">
            <label class="form-label" for="email">Email<span class="text-danger ms-1">*</span></label>
            <input wire:model="email" type="email" id="email" class="form-control @error('email') is-invalid @enderror"
                   placeholder="you@yourlab.com" autocomplete="username" autofocus>
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-5">
            <label class="form-label" for="password">Password<span class="text-danger ms-1">*</span></label>
            <div class="input-group has-validation">
                <input wire:model="password" type="password" id="password" class="form-control @error('password') is-invalid @enderror"
                       placeholder="Enter your password" autocomplete="current-password">
                <button type="button" class="input-group-text bg-transparent toggle-password" aria-label="Show password" aria-pressed="false">
                    <i class="ri-eye-off-line text-muted"></i>
                </button>
                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-5">
            <div class="form-check form-check-sm d-flex align-items-center gap-2 mb-0">
                <input wire:model="remember" class="form-check-input" type="checkbox" id="remember">
                <label class="form-check-label" for="remember">Remember me</label>
            </div>
            <a href="{{ route('password.request') }}" wire:navigate class="fs-14 text-muted">Forgot your password?</a>
        </div>

        <button type="submit" class="btn btn-primary rounded-2 w-100" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">Sign in</span>
            <span wire:loading wire:target="login"><i class="ri-loader-2-fill me-1"></i>Please wait…</span>
        </button>

        <p class="mb-0 mt-5 text-muted text-center">
            Are you a patient?
            <a href="{{ route('portal.login') }}" wire:navigate class="text-primary fw-medium ms-1">Customer portal</a>
        </p>
    </form>
</div>
