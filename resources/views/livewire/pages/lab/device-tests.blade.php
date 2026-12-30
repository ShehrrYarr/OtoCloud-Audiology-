<?php

use App\DeviceTests\ClientMatcher;
use App\DeviceTests\DeviceTestInbox;
use App\Models\DeviceTest;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Tests that arrived from the Sentiero. Those that did not match exactly one client wait here,
 * grouped by the person typed on the device, until someone chooses the client.
 */
new #[Layout('layouts.app')] #[Title('Device tests')] class extends Component {
    use WithPagination;

    /** Newest waiting tests looked at in one go. */
    private const WAITING_LIMIT = 100;

    protected string $paginationTheme = 'bootstrap';

    #[Url(except: 'waiting')]
    public string $tab = 'waiting';

    /** The group (first test's id) whose client is being searched. */
    public ?int $choosing = null;

    public string $search = '';

    public function show(string $tab): void
    {
        abort_unless(in_array($tab, ['waiting', 'filed', 'removed'], true), 400);
        $this->reset('choosing', 'search');
        $this->tab = $tab;
        $this->resetPage();
    }

    #[Computed]
    public function counts(): array
    {
        return [
            'waiting' => DeviceTest::waiting()->count(),
            'filed' => DeviceTest::whereNotNull('patient_id')->count(),
            'removed' => DeviceTest::whereNotNull('dismissed_at')->count(),
        ];
    }

    /** @return Collection<int, Collection<int, DeviceTest>> waiting tests, one group per person on the device */
    #[Computed]
    public function groups(): Collection
    {
        return DeviceTest::waiting()->select($this->columns())->latest('tested_at')->latest('id')->limit(self::WAITING_LIMIT)->get()
            ->groupBy(fn (DeviceTest $t) => $this->personKey($t))->values();
    }

    #[Computed]
    public function tests()
    {
        return DeviceTest::query()->select($this->columns())->with('patient')
            ->when($this->tab === 'filed', fn ($q) => $q->whereNotNull('patient_id')->latest('filed_at'), fn ($q) => $q->whereNotNull('dismissed_at')->latest('dismissed_at'))
            ->latest('id')->paginate(15);
    }

    #[Computed]
    public function found(): Collection
    {
        $term = trim($this->search);

        return $term === '' ? collect() : Patient::query()
            ->where(function ($q) use ($term) {
                $q->where('person_id', 'like', "{$term}%");
                $q->orWhere(function ($q) use ($term) {
                    foreach (preg_split('/\s+/', $term) as $word) {
                        $q->where(fn ($q) => $q->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%"));
                    }
                });
            })
            ->orderBy('first_name')->orderBy('last_name')->limit(8)->get();
    }

    public function suggestions(DeviceTest $test): Collection
    {
        return app(ClientMatcher::class)->suggestions($test);
    }

    public function choose(?int $testId): void
    {
        $this->choosing = $this->choosing === $testId ? null : $testId;
        $this->search = '';
    }

    /** Files every waiting test of the same person on the device under this client. */
    public function assign(int $testId, int $patientId, DeviceTestInbox $inbox): void
    {
        $tests = $this->groupOf($testId);
        $client = Patient::findOrFail($patientId);
        $this->authorize('update', $client);

        $tests->each(fn (DeviceTest $test) => $inbox->file($test, $client));
        $this->changed($tests->count().' '.Str::plural('test', $tests->count()).' saved for '.$client->full_name.'.');
    }

    public function dismiss(int $testId, DeviceTestInbox $inbox): void
    {
        $tests = $this->groupOf($testId);
        $tests->each(fn (DeviceTest $test) => $inbox->dismiss($test));
        $this->changed('Removed from the waiting list.', 'secondary');
    }

    public function putBack(int $testId, DeviceTestInbox $inbox): void
    {
        $inbox->putBack(DeviceTest::findOrFail($testId));
        $this->changed('The test is back in the waiting list.');
    }

    /** @return Collection<int, DeviceTest> */
    private function groupOf(int $testId): Collection
    {
        $test = DeviceTest::waiting()->find($testId);
        abort_unless($test !== null, 409, 'This test is no longer waiting.');

        return $this->groups->first(fn (Collection $group) => $group->contains('id', $testId)) ?? collect([$test]);
    }

    private function changed(string $message, string $type = 'success'): void
    {
        $this->reset('choosing', 'search');
        unset($this->groups, $this->counts, $this->tests);
        $this->dispatch('toast', message: $message, type: $type);
    }

    private function personKey(DeviceTest $t): string
    {
        return json_encode([$t->patient_number, ClientMatcher::nameKey($t->patient_name), $t->patient_birth_date?->toDateString()]);
    }

    /** Everything except the large measurement data. */
    private function columns(): array
    {
        return ['id', 'lab_id', 'type', 'ear', 'tested_at', 'patient_number', 'patient_name', 'patient_birth_date',
            'patient_id', 'audiology_session_id', 'session_created', 'filed_by', 'filed_at', 'dismissed_at'];
    }
}; ?>

<div>
    <x-page-header title="Device tests" subtitle="ABR and TEOAE tests sent from the Sentiero.">
        <a href="{{ route('lab.helper') }}" wire:navigate class="btn btn-light"><i class="ri-usb-line me-1" aria-hidden="true"></i>Connected computers</a>
    </x-page-header>

    <ul class="nav nav-tabs mb-4" aria-label="Device tests">
        @foreach (['waiting' => 'Waiting for a client', 'filed' => 'Saved', 'removed' => 'Removed'] as $key => $label)
            <li class="nav-item" wire:key="tab-{{ $key }}">
                <button type="button" wire:click="show('{{ $key }}')" @class(['nav-link', 'active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                    {{ $label }} <span @class(['badge ms-1', $key === 'waiting' && $this->counts[$key] ? 'bg-warning-subtle text-warning-emphasis' : 'bg-secondary-subtle text-secondary-emphasis'])>{{ $this->counts[$key] }}</span>
                </button>
            </li>
        @endforeach
    </ul>

    @if ($tab === 'waiting')
        @forelse ($this->groups as $group)
            @php($first = $group->first())
            <div class="card mb-3" wire:key="group-{{ $first->id }}-{{ $group->count() }}">
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-lg-5">
                            <div class="fs-12 text-muted mb-1">On the Sentiero</div>
                            <h5 class="fw-semibold mb-1">{{ $first->patient_name ?? 'No name' }}</h5>
                            <div class="text-muted fs-13 mb-3">ID {{ $first->patient_number ?? '—' }} · born {{ $first->patient_birth_date?->format('d M Y') ?? '—' }}</div>
                            <ul class="list-unstyled mb-0 d-grid gap-1">
                                @foreach ($group as $test)
                                    <li wire:key="test-{{ $test->id }}">
                                        <span @class(['badge me-1', $test->ear === 'right' ? 'bg-danger-subtle text-danger-emphasis' : 'bg-primary-subtle text-primary-emphasis'])>{{ ucfirst($test->ear) }}</span>
                                        <span class="fw-medium">{{ DeviceTest::TYPES[$test->type] }}</span>
                                        <span class="text-muted fs-13">{{ $test->tested_at->format('d M Y, g:i A') }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="col-lg-7">
                            <div class="fs-12 text-muted mb-1">Which client is this?</div>
                            <ul class="list-group mb-3">
                                @forelse ($this->suggestions($first) as $s)
                                    <li class="list-group-item d-flex flex-wrap align-items-center gap-2" wire:key="s-{{ $first->id }}-{{ $s['patient']->id }}">
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="fw-medium">{{ $s['patient']->full_name }}</div>
                                            <div class="fs-13 text-muted">ID {{ $s['patient']->person_id }} · born {{ $s['patient']->birth_date->format('d M Y') }}</div>
                                            <div class="fs-12 mt-1 d-flex flex-wrap gap-2">
                                                @foreach (['number' => 'ID', 'name' => 'Name', 'birth_date' => 'Birth date'] as $key => $label)
                                                    <span @class([$s[$key] ? 'text-success-emphasis' : 'text-danger-emphasis'])>
                                                        <i class="{{ $s[$key] ? 'ri-check-line' : 'ri-close-line' }}" aria-hidden="true"></i>{{ $label }} {{ $s[$key] ? 'same' : 'different' }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        </div>
                                        <button type="button" @class(['btn btn-sm flex-shrink-0', $loop->first && $s['number'] + $s['name'] + $s['birth_date'] >= 2 ? 'btn-primary' : 'btn-outline-primary']) wire:click="assign({{ $first->id }}, {{ $s['patient']->id }})"
                                                aria-label="Save for {{ $s['patient']->full_name }}, ID {{ $s['patient']->person_id }}">This client</button>
                                    </li>
                                @empty
                                    <li class="list-group-item text-muted">No similar client found. Search for one, or add the client first.</li>
                                @endforelse
                            </ul>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-light" wire:click="choose({{ $first->id }})" aria-expanded="{{ $choosing === $first->id ? 'true' : 'false' }}">
                                    <i class="ri-search-line me-1" aria-hidden="true"></i>Another client
                                </button>
                                <button type="button" class="btn btn-sm btn-light text-danger" wire:click="dismiss({{ $first->id }})" aria-label="Not needed: remove the tests of {{ $first->patient_name ?? 'this person' }}">Not needed</button>
                            </div>

                            @if ($choosing === $first->id)
                                <div class="mt-3">
                                    <input type="search" wire:model.live.debounce.300ms="search" class="form-control" aria-label="Search clients" placeholder="Search name or Person ID…" autofocus>
                                    @if (trim($search) !== '')
                                        <div class="list-group mt-2">
                                            @forelse ($this->found as $client)
                                                <button type="button" class="list-group-item list-group-item-action" wire:key="f-{{ $client->id }}" wire:click="assign({{ $first->id }}, {{ $client->id }})">
                                                    <span class="fw-medium">{{ $client->full_name }}</span>
                                                    <span class="text-muted fs-13">ID {{ $client->person_id }} · born {{ $client->birth_date->format('d M Y') }}</span>
                                                </button>
                                            @empty
                                                <div class="list-group-item text-muted">No clients found.</div>
                                            @endforelse
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="card mb-0"><div class="card-body text-center text-muted py-5">No tests are waiting. New ones appear here when their client is not certain.</div></div>
        @endforelse
        @if ($this->counts['waiting'] > $this->groups->flatten()->count())
            <p class="text-muted fs-13 mb-0">Only the newest {{ $this->groups->flatten()->count() }} are shown. The others follow when these are done.</p>
        @endif
    @else
        <div class="card mb-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="bg-body-tertiary">
                        <tr>
                            <th scope="col">Test</th><th scope="col">Tested</th><th scope="col">On the Sentiero</th>
                            @if ($tab === 'filed')<th scope="col">Client</th>@endif
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->tests as $test)
                            <tr wire:key="row-{{ $test->id }}">
                                <td class="fw-medium">{{ $test->label() }}</td>
                                <td class="text-nowrap">{{ $test->tested_at->format('d M Y, g:i A') }}</td>
                                <td><div>{{ $test->patient_name ?? '—' }}</div><div class="fs-12 text-muted">ID {{ $test->patient_number ?? '—' }}</div></td>
                                @if ($tab === 'filed')
                                    <td>
                                        <a href="{{ route('lab.suite', ['patient' => $test->patient_id, 'test' => $test->suiteTab(), 'session' => $test->audiology_session_id]) }}" wire:navigate class="fw-medium">{{ $test->patient->full_name }}</a>
                                        <div class="fs-12 text-muted">{{ $test->filed_by === 'auto' ? 'Saved automatically' : 'Chosen by you' }}</div>
                                    </td>
                                @endif
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-light" wire:click="putBack({{ $test->id }})" aria-label="{{ $tab === 'filed' ? 'Wrong client' : 'Put back' }}: {{ $test->label() }} of {{ $test->patient_name ?? 'unknown' }}">
                                        {{ $tab === 'filed' ? 'Wrong client' : 'Put back' }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-5">{{ $tab === 'filed' ? 'No tests saved yet.' : 'Nothing was removed.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($this->tests->hasPages())<div class="card-footer">{{ $this->tests->links() }}</div>@endif
        </div>
    @endif
</div>
