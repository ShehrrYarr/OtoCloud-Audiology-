<?php

use App\Actions\Auth\CompleteLogin;
use App\Enums\Role;
use App\Models\User;
use App\Offline\Laptop;
use App\Offline\LeaveClinic;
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

    /** The questions before this laptop is used for another clinic are open. */
    public bool $leaving = false;

    public string $leavePin = '';

    public function mount(): void
    {
        if (! LeaveClinic::isUnderWay() && Auth::user()?->isLabAdmin()) {
            $this->redirect(ShopUrl::home(Auth::user()));
        }
    }

    public function rendering($view): void
    {
        $view->title('Enter PIN')->layoutData([
            'heading' => Laptop::lab()?->name, 'subheading' => 'OtoCloud on this laptop',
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
        abort_unless(Laptop::is() && ! LeaveClinic::isUnderWay(), 404);
        if (! $this->isRight('pin')) {
            return;
        }
        if ($problem = Laptop::lab()->accessProblem()) {
            $this->addError('pin', $problem);

            return;
        }
        $admin = User::where('lab_id', Laptop::lab()->id)->where('role', Role::LabAdmin->value)->firstOrFail();
        $complete->handle($admin);
        $this->redirect(ShopUrl::home($admin));
    }

    public function askToLeave(bool $ask = true): void
    {
        $this->leaving = $ask;
        $this->reset('pin', 'leavePin');
        $this->resetValidation();
        Laptop::put(['leave_problem' => null]);
    }

    /** Takes the clinic off this laptop. The worker does it; this page then shows how far it is. */
    public function leave(LeaveClinic $leave): void
    {
        abort_unless(Laptop::is() && Laptop::isReady() && ! LeaveClinic::isUnderWay(), 404);
        if (! $this->isRight('leavePin')) {
            return;
        }
        if ($problem = $leave->request()) {
            $this->addError('leavePin', $problem);

            return;
        }
        $this->redirectRoute('laptop.pin');
    }

    private function isRight(string $field): bool
    {
        $pin = $this->{$field};
        $this->{$field} = '';
        $this->resetValidation();

        if ($this->wait()) {
            return false;
        }
        // Counted in the database, so starting the laptop again does not give new tries.
        $tries = (int) Laptop::get('pin_tries', 0) + 1;
        Laptop::put(['pin_tries' => $tries]);

        if (! Laptop::pinHash() || ! Hash::check($pin, Laptop::pinHash())) {
            if ($tries >= self::TRIES) {
                Laptop::put(['pin_tries' => 0, 'pin_locked_until' => now()->timestamp + self::WAIT_MINUTES * 60]);

                return false;
            }
            $left = self::TRIES - $tries;
            $this->addError($field, 'This PIN is not right. '.$left.' '.str('try')->plural($left).' left.');

            return false;
        }

        Laptop::put(['pin_tries' => 0, 'pin_locked_until' => 0]);

        return true;
    }
}; ?>

<div>
    @php $closed = LeaveClinic::isUnderWay() ? null : Laptop::lab()?->accessProblem(); @endphp
    @if (session('status') && session('status') !== $closed)
        <div class="alert alert-warning" role="status">{{ session('status') }}</div>
    @endif

    @if (LeaveClinic::isUnderWay())
        <div class="text-center" role="status" x-data x-init="setTimeout(() => location.reload(), 2500)">
            <div class="spinner-border text-primary mb-4" aria-hidden="true"></div>
            <h5>Removing this clinic from the laptop</h5>
            <p class="text-muted mb-0">Entries that are still waiting are sent first. Keep the laptop on. Afterwards OtoCloud asks for the setup code of the other clinic.</p>
        </div>
    @elseif ($minutes = $this->wait())
        <div class="alert alert-danger text-center" role="alert" wire:poll.20s>
            Too many wrong PINs. Try again in {{ $minutes }} {{ Str::plural('minute', $minutes) }}.
        </div>
    @elseif ($leaving)
        <form wire:submit="leave" novalidate>
            <h5 class="text-center">Use this laptop for another clinic</h5>
            <p class="text-muted fs-14">This removes <strong>{{ Laptop::lab()->name }}</strong> and all its data from this laptop. Everything stays on the website. If something was not sent yet, nothing is removed.</p>
            <p class="text-muted fs-14">You need the internet and a setup code of the other clinic: on its website page, open Lab settings, then Offline.</p>
            <label class="form-label" for="leave-pin">PIN of {{ Laptop::lab()->name }}</label>
            <input id="leave-pin" type="password" wire:model="leavePin" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" x-data x-init="$el.focus()" x-on:input="$el.value = $el.value.replace(/\D/g, '')"
                   class="form-control form-control-lg text-center fs-2 oto-pin @error('leavePin') is-invalid @enderror" @error('leavePin') aria-describedby="leave-pin-error" @enderror>
            @error('leavePin') <div class="invalid-feedback" id="leave-pin-error">{{ $message }}</div> @enderror
            <button type="submit" class="btn btn-danger rounded-2 w-100 mt-4" wire:loading.attr="disabled" wire:target="leave">Remove this clinic from the laptop</button>
            <button type="button" class="btn btn-light rounded-2 w-100 mt-2" wire:click="askToLeave(false)">Cancel</button>
        </form>
    @else
        @if ($problem = Laptop::get('leave_problem'))
            <div class="alert alert-warning" role="alert">{{ $problem }}</div>
        @elseif ((Laptop::get('error')['kind'] ?? null) === 'disconnected')
            <div class="alert alert-warning" role="alert">{{ Laptop::get('error')['message'] }} What you enter here does not reach the website.</div>
        @endif
        @if ($closed && ! $errors->has('pin'))
            <div class="alert alert-warning" role="alert">{{ $closed }}</div>
        @endif
        <form wire:submit="login" novalidate>
            <label class="form-label d-block text-center" for="pin">6-digit PIN</label>
            <input id="pin" type="password" wire:model="pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" autofocus
                   x-data x-on:input="$el.value = $el.value.replace(/\D/g, ''); if ($el.value.length === 6) $nextTick(() => $wire.login())"
                   class="form-control form-control-lg text-center fs-2 oto-pin @error('pin') is-invalid @enderror" @error('pin') aria-describedby="pin-error" @enderror>
            @error('pin') <div class="invalid-feedback text-center" id="pin-error">{{ $message }}</div> @enderror
            <button type="submit" class="btn btn-primary rounded-2 w-100 mt-4" wire:loading.attr="disabled" wire:target="login">Open OtoCloud</button>
        </form>
        <p class="text-muted text-center fs-13 mt-4 mb-0">Forgot the PIN? Set a new one on the website under Lab settings, Offline. This laptop learns it the next time it has internet.</p>
        <p class="text-center mt-3 mb-0"><button type="button" class="btn btn-link btn-sm" wire:click="askToLeave">Use this laptop for another clinic</button></p>
    @endif
</div>
