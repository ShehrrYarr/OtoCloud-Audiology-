<?php

use App\Actions\Auth\AuthenticateCustomer;
use App\Actions\Auth\CompleteLogin;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new
#[Layout('layouts.auth', ['heading' => 'Customer portal', 'subheading' => 'See your hearing test results, appointments and reports.', 'bannerTitle' => 'Your hearing results, anytime', 'bannerText' => 'Sign in with the email, mobile number or CNIC your lab registered for you.'])]
#[Title('Customer portal sign in')]
class extends Component {
    #[Validate('required|string|max:255', as: 'email, mobile or CNIC')]
    public string $identifier = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function login(AuthenticateCustomer $authenticate, CompleteLogin $completeLogin): void
    {
        $this->validate();

        $accounts = $authenticate->handle($this->identifier, $this->password);

        if ($accounts->count() === 1) {
            $completeLogin->handle($accounts->first(), $this->remember);
            $this->redirectIntended(route('portal.dashboard'), navigate: true);

            return;
        }

        // Same identifier + password at several labs: let the customer choose.
        session()->put(AuthenticateCustomer::PENDING_SESSION_KEY, [
            'ids' => $accounts->pluck('id')->all(),
            'remember' => $this->remember,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        $this->redirectRoute('portal.choose-lab', navigate: true);
    }
}; ?>

<div>
    <form wire:submit="login" class="form-custom" novalidate>
        <div class="mb-5">
            <label class="form-label" for="identifier">Email, mobile number or CNIC<span class="text-danger ms-1">*</span></label>
            <input wire:model="identifier" type="text" id="identifier" class="form-control @error('identifier') is-invalid @enderror"
                   placeholder="name@email.com · 0300-1234567 · 31202-1234567-8" autocomplete="username" autofocus>
            @error('identifier') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">Dashes and spaces are optional.</div>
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
            <div class="form-text">Forgot it? Ask your lab to reset your portal password.</div>
        </div>

        <div class="form-check form-check-sm d-flex align-items-center gap-2 mb-5">
            <input wire:model="remember" class="form-check-input" type="checkbox" id="remember">
            <label class="form-check-label" for="remember">Remember me</label>
        </div>

        <button type="submit" class="btn btn-primary rounded-2 w-100" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">Sign in</span>
            <span wire:loading wire:target="login"><i class="ri-loader-2-fill me-1"></i>Please wait…</span>
        </button>

        <p class="mb-0 mt-5 text-muted text-center">
            Work at a lab?
            <a href="{{ route('login') }}" wire:navigate class="text-primary fw-medium ms-1">Lab Admin sign in</a>
        </p>
    </form>
</div>
