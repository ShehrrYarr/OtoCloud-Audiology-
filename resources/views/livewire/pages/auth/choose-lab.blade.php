<?php

use App\Actions\Auth\AuthenticateCustomer;
use App\Actions\Auth\CompleteLogin;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new
#[Layout('layouts.auth', ['heading' => 'Choose your lab', 'subheading' => 'Your details match accounts at more than one lab.'])]
#[Title('Choose your lab')]
class extends Component {
    public function mount(): void
    {
        if ($this->accounts()->isEmpty()) {
            session()->forget(AuthenticateCustomer::PENDING_SESSION_KEY);
            $this->redirectRoute('portal.login', navigate: true);
        }
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function accounts(): Collection
    {
        $pending = session(AuthenticateCustomer::PENDING_SESSION_KEY);

        if (! $pending || $pending['expires_at'] < now()->timestamp) {
            return collect();
        }

        return User::query()
            ->with('lab')
            ->whereIn('id', $pending['ids'])
            ->where('role', Role::Customer->value)
            ->get()
            ->filter(fn (User $user) => (bool) $user->lab?->hasAccess())
            ->values();
    }

    public function choose(int $userId, CompleteLogin $completeLogin): void
    {
        $user = $this->accounts()->firstWhere('id', $userId);
        abort_unless($user, 403);

        $remember = (bool) session(AuthenticateCustomer::PENDING_SESSION_KEY.'.remember');
        session()->forget(AuthenticateCustomer::PENDING_SESSION_KEY);

        $completeLogin->handle($user, $remember);
        $this->redirectRoute('portal.dashboard', navigate: true);
    }
}; ?>

<div>
    <div class="list-group">
        @foreach ($this->accounts as $account)
            <button type="button" wire:key="lab-choice-{{ $account->id }}" wire:click="choose({{ $account->id }})"
                    class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                <span class="avatar-item avatar avatar-title bg-primary-subtle text-primary fw-semibold">{{ $account->lab->code }}</span>
                <span class="flex-grow-1 text-start">
                    <span class="d-block fw-semibold">{{ $account->lab->name }}</span>
                    <span class="d-block fs-12 text-muted">{{ $account->lab->city }}</span>
                </span>
                <i class="ri-arrow-right-s-line fs-5 text-muted"></i>
            </button>
        @endforeach
    </div>
    <p class="mb-0 mt-5 text-center">
        <a href="{{ route('portal.login') }}" wire:navigate class="text-muted fs-14">Back to sign in</a>
    </p>
</div>
