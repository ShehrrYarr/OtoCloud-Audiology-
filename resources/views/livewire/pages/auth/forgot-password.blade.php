<?php

use App\Enums\Role;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new
#[Layout('layouts.auth', ['heading' => 'Reset your password', 'subheading' => 'Lab admins: we\'ll email you a reset link.', 'shopBranding' => true])]
#[Title('Forgot password')]
class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    public bool $sent = false;

    public function sendLink(): void
    {
        $this->validate();

        $key = 'password-reset:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', trans('passwords.throttled'));

            return;
        }
        RateLimiter::hit($key, 300);

        // Only this shop's lab admin resets by email; patients get new passwords from their lab.
        Password::sendResetLink([
            'email' => mb_strtolower($this->email),
            'role' => Role::LabAdmin->value,
            'lab_id' => \App\Http\Middleware\ResolveShop::current()?->id ?? 0,
        ]);

        // Same answer whether or not the address exists, so accounts can't be probed.
        $this->sent = true;
    }
}; ?>

<div>
    @if ($sent)
        <div class="alert alert-success" role="status">
            If that email belongs to a lab admin account, a reset link is on its way. It expires in 60 minutes.
        </div>
    @else
        <form wire:submit="sendLink" class="form-custom" novalidate>
            <div class="mb-5">
                <label class="form-label" for="email">Email</label>
                <input wire:model="email" type="email" id="email" class="form-control @error('email') is-invalid @enderror" autocomplete="username" autofocus>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-primary rounded-2 w-100" wire:loading.attr="disabled">Email reset link</button>
        </form>
    @endif
    <p class="mb-0 mt-5 text-center">
        <a href="{{ route('shop.login', ['as' => 'admin']) }}" wire:navigate class="text-muted fs-14">Back to sign in</a>
    </p>
</div>
