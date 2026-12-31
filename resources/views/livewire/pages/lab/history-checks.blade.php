<?php

use App\Models\Lab;
use App\Reports\HistoryChecks;
use App\Services\AuditLogger;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/* Lab settings › History checks: the lab's own Yes / No checks for "History and complaint" on the Report tab. */
new #[Layout('layouts.app')] #[Title('History checks')] class extends Component {
    /** The check in the pop-up; null while adding one. */
    #[Locked]
    public ?string $editing = null;

    public string $group = '';

    public string $label = '';

    public string $yes = '';

    public string $no = '';

    public bool $ear = false;

    public string $choices = '';

    public bool $time = false;

    public bool $all_no = true;

    /** The group in the pop-up; null while adding one. */
    #[Locked]
    public ?string $editingGroup = null;

    public string $groupName = '';

    #[Computed]
    public function lab(): Lab
    {
        return Lab::findOrFail(auth()->user()->lab_id);
    }

    #[Computed]
    public function groups(): array
    {
        return HistoryChecks::forLab($this->lab);
    }

    public function create(string $group): void
    {
        $this->indexOf($group);
        $this->reset('editing', 'label', 'yes', 'no', 'ear', 'choices', 'time', 'all_no');
        $this->resetValidation();
        $this->group = $group;
        $this->dispatch('open-modal', name: 'check-form');
    }

    public function edit(string $id): void
    {
        [$g, $c] = $this->find($id);
        $check = $this->groups[$g]['checks'][$c];
        $this->resetValidation();
        $this->fill([...collect($check)->only('label', 'yes', 'no', 'ear', 'time', 'all_no')->all(), 'choices' => HistoryChecks::choicesText($check['choices']), 'editing' => $id, 'group' => $this->groups[$g]['id']]);
        $this->dispatch('open-modal', name: 'check-form');
    }

    public function save(): void
    {
        $this->validate([
            'group' => ['required', 'string'],
            'label' => ['required', 'string', 'max:60'],
            'yes' => ['nullable', 'string', 'max:150'],
            'no' => ['nullable', 'string', 'max:150'],
            'choices' => ['nullable', 'string', 'max:2000'],
        ], [], ['label' => 'name', 'yes' => 'Yes sentence', 'no' => 'No sentence']);

        if ($this->ear && ! HistoryChecks::hasPlaceForEar($this->yes)) {
            $this->addError('yes', 'Write [ear] where right, left or B/L belongs, for example "Pain in [ear] ear."');

            return;
        }
        $lists = collect(HistoryChecks::choices($this->choices));
        $tooMuch = match (true) {
            $lists->count() > HistoryChecks::MAX_LISTS => 'At most '.HistoryChecks::MAX_LISTS.' lines, please.',
            $lists->contains(fn ($list) => count($list) > HistoryChecks::MAX_CHOICES) => 'At most '.HistoryChecks::MAX_CHOICES.' choices on one line, please.',
            $lists->flatten()->contains(fn ($choice) => mb_strlen($choice) > HistoryChecks::CHOICE_LENGTH) => 'Please keep each choice under '.HistoryChecks::CHOICE_LENGTH.' characters.',
            $lists->flatten()->duplicates()->isNotEmpty() => 'Each choice can be there only once.',
            default => null,
        };
        if ($tooMuch) {
            $this->addError('choices', $tooMuch);

            return;
        }
        $groups = $this->groups;
        $target = $this->indexOf($this->group);
        $same = collect($groups)->flatMap(fn ($g) => $g['checks'])
            ->first(fn ($c) => $c['id'] !== $this->editing && Str::lower($c['label']) === Str::lower(Str::squish($this->label)));
        if ($same) {
            $this->addError('label', 'There is already a check with this name.');

            return;
        }

        $hidden = false;
        $place = null;
        if ($this->editing !== null) {
            [$g, $c] = $this->find($this->editing);
            $hidden = $groups[$g]['checks'][$c]['hidden'];
            array_splice($groups[$g]['checks'], $c, 1);
            $place = $g === $target ? $c : null; // stays where it was
        }
        if (count($groups[$target]['checks']) >= HistoryChecks::MAX_CHECKS) {
            $this->addError('group', 'This group is full ('.HistoryChecks::MAX_CHECKS.' checks). Choose another one.');

            return;
        }
        $check = HistoryChecks::check($this->label, $this->yes, $this->no, $this->ear, $this->choices, $this->time, $this->all_no, $hidden, $this->editing);
        array_splice($groups[$target]['checks'], $place ?? count($groups[$target]['checks']), 0, [$check]);

        $this->store($groups, ($this->editing ? 'History check changed: ' : 'History check added: ').$check['label']);
        $this->dispatch('close-modal', name: 'check-form');
        $this->dispatch('toast', message: $this->editing ? 'Check changed.' : 'Check added.');
    }

    public function toggleHidden(string $id): void
    {
        [$g, $c] = $this->find($id);
        $groups = $this->groups;
        $hidden = $groups[$g]['checks'][$c]['hidden'] = ! $groups[$g]['checks'][$c]['hidden'];
        $this->store($groups, ($hidden ? 'History check hidden: ' : 'History check shown: ').$groups[$g]['checks'][$c]['label']);
    }

    public function delete(string $id): void
    {
        [$g, $c] = $this->find($id);
        $groups = $this->groups;
        [$gone] = array_splice($groups[$g]['checks'], $c, 1);
        $this->store($groups, 'History check deleted: '.$gone['label']);
        $this->dispatch('toast', message: "{$gone['label']} deleted.", type: 'secondary');
    }

    public function move(string $id, int $by): void
    {
        [$g, $c] = $this->find($id);
        $groups = $this->groups;
        if ($this->swap($groups[$g]['checks'], $c, $by)) {
            $this->store($groups, 'History checks reordered');
        }
    }

    public function createGroup(): void
    {
        $this->reset('editingGroup', 'groupName');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'group-form');
    }

    public function editGroup(string $id): void
    {
        $this->groupName = $this->groups[$this->indexOf($id)]['name'];
        $this->editingGroup = $id;
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'group-form');
    }

    public function saveGroup(): void
    {
        $this->groupName = Str::squish($this->groupName);
        $this->validate(['groupName' => ['required', 'string', 'max:40']], [], ['groupName' => 'name']);
        $groups = $this->groups;
        if (collect($groups)->contains(fn ($g) => $g['id'] !== $this->editingGroup && Str::lower($g['name']) === Str::lower($this->groupName))) {
            $this->addError('groupName', 'There is already a group with this name.');

            return;
        }
        if ($this->editingGroup !== null) {
            $groups[$this->indexOf($this->editingGroup)]['name'] = $this->groupName;
        } elseif (count($groups) >= HistoryChecks::MAX_GROUPS) {
            $this->addError('groupName', 'There can be '.HistoryChecks::MAX_GROUPS.' groups at most.');

            return;
        } else {
            $groups[] = ['id' => 'g'.Str::lower(Str::random(9)), 'name' => $this->groupName, 'checks' => []];
        }
        $this->store($groups, 'History check group saved: '.$this->groupName);
        $this->dispatch('close-modal', name: 'group-form');
        $this->dispatch('toast', message: 'Group saved.');
    }

    public function deleteGroup(string $id): void
    {
        $groups = $this->groups;
        [$gone] = array_splice($groups, $this->indexOf($id), 1);
        $this->store($groups, 'History check group deleted: '.$gone['name']);
        $this->dispatch('toast', message: "{$gone['name']} deleted.", type: 'secondary');
    }

    public function moveGroup(string $id, int $by): void
    {
        $groups = $this->groups;
        if ($this->swap($groups, $this->indexOf($id), $by)) {
            $this->store($groups, 'History check groups reordered');
        }
    }

    /** The checks every new lab starts with, instead of the lab's own. */
    public function useDefaults(): void
    {
        $this->store(HistoryChecks::defaults(), 'History checks set back to the defaults');
        $this->dispatch('toast', message: 'The default checks are back.');
    }

    private function store(array $groups, string $what): void
    {
        HistoryChecks::save($this->lab, array_values($groups));
        app(AuditLogger::class)->log('lab.history_checks', $this->lab, $what);
        unset($this->lab, $this->groups);
    }

    private function swap(array &$list, int $at, int $by): bool
    {
        $to = $at + ($by < 0 ? -1 : 1);
        if (! isset($list[$to])) {
            return false;
        }
        [$list[$at], $list[$to]] = [$list[$to], $list[$at]];

        return true;
    }

    private function indexOf(string $group): int
    {
        $index = array_search($group, array_column($this->groups, 'id'), true);
        abort_if($index === false, 404);

        return $index;
    }

    /** @return array{0: int, 1: int} group and place in it */
    private function find(string $check): array
    {
        foreach ($this->groups as $g => $group) {
            $c = array_search($check, array_column($group['checks'], 'id'), true);
            if ($c !== false) {
                return [$g, $c];
            }
        }
        abort(404);
    }
}; ?>

<div>
    <x-page-header title="Lab settings" subtitle="The Yes / No checks above History and complaint on the report page." />
    <x-settings-tabs active="lab.history-checks" />

    <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
        <p class="text-muted mb-0 me-auto">Changes show up on the report page the next time it is opened. Reports already written keep their text.</p>
        <button type="button" class="btn btn-light"
                x-on:click="otoConfirm('Bring back the default checks?', 'This replaces all your groups and checks, including the ones you added. Reports already written keep their text.', 'Use the defaults').then(ok => ok && $wire.useDefaults())">
            <i class="ri-restart-line me-1" aria-hidden="true"></i>Default checks
        </button>
        <button type="button" class="btn btn-primary" wire:click="createGroup"><i class="ri-add-line me-1" aria-hidden="true"></i>Add group</button>
    </div>

    <div class="row g-4">
        @forelse ($this->groups as $group)
            <div class="col-xl-6" wire:key="hg-{{ $group['id'] }}">
                <div class="card mb-0 h-100">
                    <div class="card-header d-flex flex-wrap align-items-center gap-2">
                        <h5 class="card-title mb-0 me-auto text-break">{{ $group['name'] }}</h5>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Group {{ $group['name'] }}">
                            <button type="button" class="btn btn-light" wire:click="moveGroup('{{ $group['id'] }}', -1)" @disabled($loop->first) title="Move group up" aria-label="Move group {{ $group['name'] }} up"><i class="ri-arrow-up-line" aria-hidden="true"></i></button>
                            <button type="button" class="btn btn-light" wire:click="moveGroup('{{ $group['id'] }}', 1)" @disabled($loop->last) title="Move group down" aria-label="Move group {{ $group['name'] }} down"><i class="ri-arrow-down-line" aria-hidden="true"></i></button>
                            <button type="button" class="btn btn-light" wire:click="editGroup('{{ $group['id'] }}')" title="Rename group" aria-label="Rename group {{ $group['name'] }}"><i class="ri-pencil-line" aria-hidden="true"></i></button>
                            <button type="button" class="btn btn-light text-danger" title="Delete group" aria-label="Delete group {{ $group['name'] }}"
                                    x-on:click="otoConfirm(@js('Delete '.$group['name'].'?'), @js(count($group['checks']) ? 'Its '.count($group['checks']).' '.Str::plural('check', count($group['checks'])).' are deleted as well. Reports already written keep their text.' : 'The group is empty.'), 'Delete').then(ok => ok && $wire.deleteGroup('{{ $group['id'] }}'))"><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" wire:click="create('{{ $group['id'] }}')" aria-label="Add a check to {{ $group['name'] }}"><i class="ri-add-line me-1" aria-hidden="true"></i>Add check</button>
                    </div>
                    <ul class="list-group list-group-flush">
                        @forelse ($group['checks'] as $check)
                            <li class="list-group-item d-flex align-items-center gap-2" wire:key="hc-{{ $check['id'] }}">
                                <div @class(['flex-grow-1 min-w-0', 'opacity-50' => $check['hidden']])>
                                    <span class="fw-medium">{{ $check['label'] }}</span>
                                    @if ($check['ear'])<span class="badge bg-primary-subtle text-primary-emphasis ms-1">R · L · B/L</span>@endif
                                    @if ($check['time'])<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">How long</span>@endif
                                    @if ($check['hidden'])<span class="badge bg-warning-subtle text-warning-emphasis ms-1">Hidden</span>@endif
                                    <div class="fs-12 text-muted text-break">{{ HistoryChecks::withoutEar($check['yes']) }} / {{ $check['no'] }}</div>
                                    @if ($check['choices'])<div class="fs-12 text-muted text-break">Choices: {{ collect($check['choices'])->flatten()->implode(' · ') }}</div>@endif
                                </div>
                                <div class="btn-group btn-group-sm flex-shrink-0" role="group" aria-label="{{ $check['label'] }}">
                                    <button type="button" class="btn btn-light" wire:click="move('{{ $check['id'] }}', -1)" @disabled($loop->first) title="Move up" aria-label="Move {{ $check['label'] }} up"><i class="ri-arrow-up-line" aria-hidden="true"></i></button>
                                    <button type="button" class="btn btn-light" wire:click="move('{{ $check['id'] }}', 1)" @disabled($loop->last) title="Move down" aria-label="Move {{ $check['label'] }} down"><i class="ri-arrow-down-line" aria-hidden="true"></i></button>
                                    <button type="button" class="btn btn-light" wire:click="toggleHidden('{{ $check['id'] }}')" title="{{ $check['hidden'] ? 'Show on the report page' : 'Hide from the report page' }}" aria-label="{{ $check['hidden'] ? 'Show' : 'Hide' }} {{ $check['label'] }}"><i class="{{ $check['hidden'] ? 'ri-eye-off-line' : 'ri-eye-line' }}" aria-hidden="true"></i></button>
                                    <button type="button" class="btn btn-light" wire:click="edit('{{ $check['id'] }}')" title="Edit" aria-label="Edit {{ $check['label'] }}"><i class="ri-pencil-line" aria-hidden="true"></i></button>
                                    <button type="button" class="btn btn-light text-danger" title="Delete" aria-label="Delete {{ $check['label'] }}"
                                            x-on:click="otoConfirm(@js('Delete '.$check['label'].'?'), 'Reports already written keep their text.', 'Delete').then(ok => ok && $wire.delete('{{ $check['id'] }}'))"><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                                </div>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">No checks yet.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="card mb-0"><div class="card-body text-center text-muted py-5">No checks. Add a group, or bring back the default checks.</div></div></div>
        @endforelse
    </div>

    <x-modal name="check-form" :title="$editing ? 'Edit check' : 'Add check'">
        <form wire:submit="save" novalidate>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="hc-label">Name <span class="text-danger">*</span></label>
                        <input id="hc-label" type="text" wire:model.live.debounce.300ms="label" maxlength="60" autocomplete="off" placeholder="e.g. Ear discharge" class="form-control @error('label') is-invalid @enderror">
                        @error('label') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="hc-group">Group</label>
                        <select id="hc-group" wire:model="group" class="form-select @error('group') is-invalid @enderror">
                            @foreach ($this->groups as $g)
                                <option value="{{ $g['id'] }}" wire:key="hcg-{{ $g['id'] }}">{{ $g['name'] }}</option>
                            @endforeach
                        </select>
                        @error('group') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="hc-yes">Yes writes</label>
                        <input id="hc-yes" type="text" wire:model="yes" maxlength="150" autocomplete="off" aria-describedby="hc-help"
                               placeholder="{{ trim($label) !== '' ? HistoryChecks::suggestYes($label, $ear) : 'H/O …' }}" class="form-control @error('yes') is-invalid @enderror">
                        @error('yes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="hc-no">No writes</label>
                        <input id="hc-no" type="text" wire:model="no" maxlength="150" autocomplete="off" aria-describedby="hc-help"
                               placeholder="{{ trim($label) !== '' ? HistoryChecks::suggestNo($label) : 'No H/O …' }}" class="form-control @error('no') is-invalid @enderror">
                        @error('no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text" id="hc-help">Leave these empty to use the grey sentences.</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="hc-ear" wire:model.live="ear">
                            <label class="form-check-label" for="hc-ear">Ask for the ear (R, L, B/L)</label>
                        </div>
                        @if ($ear)
                            <p class="fs-13 text-muted mb-2 ms-4 ps-2">The ear is written where <strong>[ear]</strong> stands in the Yes sentence, or right after H/O.</p>
                        @endif
                        <div class="mb-3">
                            <label class="form-label" for="hc-choices">Choices to click after Yes</label>
                            <textarea id="hc-choices" wire:model="choices" rows="2" class="form-control @error('choices') is-invalid @enderror" aria-describedby="hc-choices-help" placeholder="at times / continuous"></textarea>
                            @error('choices') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text" id="hc-choices-help">Put / between the choices. One choice per line can be on, so use a new line for choices that go together.</div>
                        </div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="hc-time" wire:model="time">
                            <label class="form-check-label" for="hc-time">Field to type how long or how often</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="hc-all" wire:model="all_no">
                            <label class="form-check-label" for="hc-all">Include in "All others No"</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'check-form' })">Cancel</button>
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add check' }}</button>
            </div>
        </form>
    </x-modal>

    <x-modal name="group-form" :title="$editingGroup ? 'Rename group' : 'Add group'">
        <form wire:submit="saveGroup" novalidate>
            <div class="modal-body">
                <label class="form-label" for="hg-name">Name <span class="text-danger">*</span></label>
                <input id="hg-name" type="text" wire:model="groupName" maxlength="40" autocomplete="off" placeholder="e.g. Medical history" class="form-control @error('groupName') is-invalid @enderror">
                @error('groupName') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" x-on:click="$dispatch('close-modal', { name: 'group-form' })">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </x-modal>
</div>
