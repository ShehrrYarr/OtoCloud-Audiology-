<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new
#[Layout('layouts.auth', ['heading' => 'Choose a new password'])]
#[Title('Reset password')]
class extends Component {
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->string('email');
    }

    public function resetPassword(AuditLogger $audit): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            [
                'email' => mb_strtolower($this->email),
                'role' => [Role::LabAdmin->value, Role::SuperAdmin->value],
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user) use ($audit) {
                $user->forceFill([
                    'password' => $this->password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
                $audit->log('auth.password_reset', $user, 'Password reset by email link', actor: $user);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', __($status));

            return;
        }

        $user = User::where('email', mb_strtolower($this->email))->whereIn('role', [Role::LabAdmin->value, Role::SuperAdmin->value])->first();

        session()->flash('status', __($status));
        $this->redirectRoute($user?->role->loginRoute() ?? 'login', navigate: true);
    }
}; ?>

<div>
    <form wire:submit="resetPassword" class="form-custom" novalidate>
        <div class="mb-5">
            <label class="form-label" for="email">Email</label>
            <input wire:model="email" type="email" id="email" class="form-control @error('email') is-invalid @enderror" autocomplete="username">
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-5">
            <label class="form-label" for="password">New password</label>
            <input wire:model="password" type="password" id="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password">
            @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-5">
            <label class="form-label" for="password_confirmation">Confirm new password</label>
            <input wire:model="password_confirmation" type="password" id="password_confirmation" class="form-control" autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary rounded-2 w-100" wire:loading.attr="disabled">Reset password</button>
    </form>
</div>
