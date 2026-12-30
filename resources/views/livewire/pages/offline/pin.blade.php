<?php

use App\Actions\Auth\CompleteLogin;
use App\Enums\Role;
use App\Models\User;
use App\Offline\Laptop;
use App\Support\ShopUrl;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/* On a clinic's laptop: sign in with the 6-digit PIN, with or without internet. */
new #[Layout('layouts.auth')] class extends Component {
    public const TRIES = 5;

    public const WAIT_MINUTES = 15;

    public string $pin = '';

    public function mount(): void
    {
        if (Auth::user()?->isLabAdmin()) {
            $this->redirect(ShopUrl::home(Auth::user()));
        }
    }

    public function rendering($view): void
    {
        $view->title('Enter PIN')->layoutData([
            'heading' => Laptop::lab()->name, 'subheading' => 'OtoCloud on this laptop',
            'bannerTitle' => 'OtoCloud without internet', 'bannerText' => 'Register clients, test and print, even when the internet is down.',
        ]);
    }

    /** Minutes until the next try, or 0. */
    public function wait(): int
    {
        return (int) ceil(max(0, (int) Laptop::get('pin_locked_until', 0) - now()->timestamp) / 60);
    }

    public function login(CompleteLogin $complete): void
    {
        abort_unless(Laptop::is(), 404);
        $pin = $this->pin;
        $this->pin = '';
        $this->resetValidation();

        if ($this->wait()) {
            return;
        }
        // Counted in the database, so starting the laptop again does not give new tries.
        $tries = (int) Laptop::get('pin_tries', 0) + 1;
        Laptop::put(['pin_tries' => $tries]);

        if (! Laptop::pinHash() || ! Hash::check($pin, Laptop::pinHash())) {
            if ($tries >= self::TRIES) {
                Laptop::put(['pin_tries' => 0, 'pin_locked_until' => now()->timestamp + self::WAIT_MINUTES * 60]);

                return;
            }
            $left = self::TRIES - $tries;
            $this->addError('pin', 'This PIN is not right. '.$left.' '.str('try')->plural($left).' left.');

            return;
        }

        Laptop::put(['pin_tries' => 0, 'pin_locked_until' => 0]);
        if ($problem = Laptop::lab()->accessProblem()) {
            $this->addError('pin', $problem);

            return;
        }
        $admin = User::where('lab_id', Laptop::lab()->id)->where('role', Role::LabAdmin->value)->firstOrFail();
        $complete->handle($admin);
        $this->redirect(ShopUrl::home($admin));
    }
}; ?>

<div>
    @if (session('status'))
        <div class="alert alert-warning" role="status">{{ session('status') }}</div>
    @endif

    @if ($minutes = $this->wait())
        <div class="alert alert-danger text-center" role="alert" wire:poll.20s>
            Too many wrong PINs. Try again in {{ $minutes }} {{ Str::plural('minute', $minutes) }}.
        </div>
    @else
        <form wire:submit="login" novalidate>
            <label class="form-label d-block text-center" for="pin">6-digit PIN</label>
            <input id="pin" type="password" wire:model="pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" autofocus
                   x-data x-on:input="$el.value = $el.value.replace(/\D/g, ''); if ($el.value.length === 6) $nextTick(() => $wire.login())"
                   class="form-control form-control-lg text-center fs-2 oto-pin @error('pin') is-invalid @enderror" @error('pin') aria-describedby="pin-error" @enderror>
            @error('pin') <div class="invalid-feedback text-center" id="pin-error">{{ $message }}</div> @enderror
            <button type="submit" class="btn btn-primary rounded-2 w-100 mt-4" wire:loading.attr="disabled" wire:target="login">Open OtoCloud</button>
        </form>
        <p class="text-muted text-center fs-13 mt-4 mb-0">Forgot the PIN? Set a new one on the website under Lab settings, Offline. This laptop learns it the next time it has internet.</p>
    @endif
</div>
