<?php

use App\Actions\Auth\AuthenticateCustomer;
use App\Actions\Auth\AuthenticateStaff;
use App\Actions\Auth\CompleteLogin;
use App\Enums\Role;
use App\Http\Middleware\ResolveShop;
use App\Models\Lab;
use App\Models\User;
use App\Support\ShopUrl;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/*
 * A shop's own sign-in page (/{slug}): Patient and Lab admin tabs, branded with the shop.
 */
new #[Layout('layouts.auth')] class extends Component {
    /** patient | admin */
    #[Url(as: 'as', except: 'patient')]
    public string $tab = 'patient';

    public string $identifier = '';

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        $this->tab = $this->tab === 'admin' ? 'admin' : 'patient';

        // Already signed in to this shop: go straight in.
        $user = Auth::user();
        if ($user && $user->lab_id === $this->shop()->id) {
            $this->redirect(ShopUrl::home($user), navigate: true);
        }
    }

    public function rendering($view): void
    {
        $view->title('Sign in · '.$this->shop()->name);
    }

    public function shop(): Lab
    {
        return ResolveShop::current() ?? abort(404);
    }

    public function loginPatient(AuthenticateCustomer $authenticate, CompleteLogin $completeLogin): void
    {
        $this->tab = 'patient';
        $this->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ], [], ['identifier' => 'email, mobile or CNIC']);

        $user = $authenticate->handle($this->identifier, $this->password, $this->shop());
        $this->signIn($user, $completeLogin);
    }

    public function loginAdmin(AuthenticateStaff $authenticate): void
    {
        $this->tab = 'admin';
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        // AuthenticateStaff completes the sign-in itself.
        $user = $authenticate->handle($this->email, $this->password, Role::LabAdmin, $this->remember, $this->shop());
        $this->goHome($user);
    }

    private function signIn(User $user, CompleteLogin $completeLogin): void
    {
        $completeLogin->handle($user, $this->remember);
        $this->goHome($user);
    }

    /** Back to the page they asked for, if it belongs to this shop; otherwise their home. */
    private function goHome(User $user): void
    {
        $intended = (string) session()->pull('url.intended');
        $portal = url($this->shop()->slug.'/portal');
        $inArea = $user->role === Role::Customer
            ? str_starts_with($intended, $portal)
            : str_starts_with($intended, url($this->shop()->slug).'/') && ! str_starts_with($intended, $portal);

        $this->redirect($inArea ? $intended : ShopUrl::home($user), navigate: true);
    }
}; ?>

<div x-data="{ tab: $wire.entangle('tab') }">
    @if ($problem = $this->shop()->accessProblem())
        <div class="alert alert-warning" role="status">{{ str_replace('Your lab', 'This lab', $problem) }}</div>
    @endif

    <div class="oto-login-tabs mb-5" role="tablist" aria-label="Sign in as">
        <button type="button" role="tab" id="tab-patient" aria-controls="panel-patient"
                :aria-selected="tab === 'patient' ? 'true' : 'false'" :tabindex="tab === 'patient' ? 0 : -1"
                x-on:click="tab = 'patient'" x-on:keydown.right.prevent="tab = 'admin'; $nextTick(() => $refs.adminTab.focus())">
            <i class="ri-user-heart-line me-1" aria-hidden="true"></i>Patient
        </button>
        <button type="button" role="tab" id="tab-admin" x-ref="adminTab" aria-controls="panel-admin"
                :aria-selected="tab === 'admin' ? 'true' : 'false'" :tabindex="tab === 'admin' ? 0 : -1"
                x-on:click="tab = 'admin'" x-on:keydown.left.prevent="tab = 'patient'; $nextTick(() => $el.previousElementSibling.focus())">
            <i class="ri-stethoscope-line me-1" aria-hidden="true"></i>Lab admin
        </button>
    </div>

    {{-- Patient --}}
    <div id="panel-patient" role="tabpanel" aria-labelledby="tab-patient" x-show="tab === 'patient'" @if ($tab !== 'patient') x-cloak @endif>
        <p class="text-muted mb-4">See your hearing test results, appointments and reports.</p>
        <form wire:submit="loginPatient" class="form-custom" novalidate>
            <div class="mb-5">
                <label class="form-label" for="identifier">Email, mobile number or CNIC<span class="text-danger ms-1">*</span></label>
                <input wire:model="identifier" type="text" id="identifier" class="form-control @error('identifier') is-invalid @enderror"
                       placeholder="name@email.com · 0300-1234567 · 31202-1234567-8" autocomplete="username">
                @error('identifier') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="form-text">Dashes and spaces are optional.</div>
            </div>

            <div class="mb-5">
                <label class="form-label" for="patient-password">Password<span class="text-danger ms-1">*</span></label>
                <div class="input-group has-validation">
                    <input wire:model="password" type="password" id="patient-password" class="form-control @error('password') is-invalid @enderror"
                           placeholder="Enter your password" autocomplete="current-password">
                    <button type="button" class="input-group-text bg-transparent toggle-password" aria-label="Show password" aria-pressed="false">
                        <i class="ri-eye-off-line text-muted"></i>
                    </button>
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-text">Forgot it? Ask {{ $this->shop()->name }} to reset your portal password.</div>
            </div>

            <div class="form-check form-check-sm d-flex align-items-center gap-2 mb-5">
                <input wire:model="remember" class="form-check-input" type="checkbox" id="patient-remember">
                <label class="form-check-label" for="patient-remember">Remember me</label>
            </div>

            <button type="submit" class="btn btn-primary rounded-2 w-100">Sign in</button>
        </form>
    </div>

    {{-- Lab admin --}}
    <div id="panel-admin" role="tabpanel" aria-labelledby="tab-admin" x-show="tab === 'admin'" @if ($tab !== 'admin') x-cloak @endif>
        <p class="text-muted mb-4">Manage clients, audiograms, tympanometry and reports.</p>
        <form wire:submit="loginAdmin" class="form-custom" novalidate>
            <div class="mb-5">
                <label class="form-label" for="email">Email<span class="text-danger ms-1">*</span></label>
                <input wire:model="email" type="email" id="email" class="form-control @error('email') is-invalid @enderror"
                       placeholder="you@yourlab.com" autocomplete="username">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="mb-5">
                <label class="form-label" for="admin-password">Password<span class="text-danger ms-1">*</span></label>
                <div class="input-group has-validation">
                    <input wire:model="password" type="password" id="admin-password" class="form-control @error('password') is-invalid @enderror"
                           placeholder="Enter your password" autocomplete="current-password">
                    <button type="button" class="input-group-text bg-transparent toggle-password" aria-label="Show password" aria-pressed="false">
                        <i class="ri-eye-off-line text-muted"></i>
                    </button>
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-5">
                <div class="form-check form-check-sm d-flex align-items-center gap-2 mb-0">
                    <input wire:model="remember" class="form-check-input" type="checkbox" id="admin-remember">
                    <label class="form-check-label" for="admin-remember">Remember me</label>
                </div>
                <a href="{{ route('password.request') }}" wire:navigate class="fs-14 text-muted">Forgot your password?</a>
            </div>

            <button type="submit" class="btn btn-primary rounded-2 w-100">Sign in</button>
        </form>
    </div>
</div>
