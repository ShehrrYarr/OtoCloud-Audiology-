@props(['options', 'model', 'id' => 'referred-by', 'error' => null])
{{--
    Searchable "Referred by" list with quick add (resources/js/components/doctor-picker.js).
    The page component provides quickAddDoctor(name, force). Give it a wire:key that changes
    with the record, so the list is rebuilt when another client is opened.
--}}
<div x-data="doctorPicker({ options: @js($options), value: $wire.entangle(@js($model)) })"
     x-on:click.outside="close()" x-on:keydown.escape.stop="close()" class="position-relative oto-doctor-picker" {{ $attributes }}>

    {{-- Chosen doctor --}}
    <template x-if="selected">
        <div class="d-flex align-items-center gap-2 border rounded-3 px-3 py-2 bg-body-tertiary">
            <i class="ri-stethoscope-line text-primary" aria-hidden="true"></i>
            <div class="flex-grow-1 min-w-0">
                <div class="fw-medium text-truncate" x-text="selected.name"></div>
                <div class="fs-12 text-muted text-truncate" x-show="selected.details" x-text="selected.details"></div>
                <div class="fs-12 text-warning-emphasis" x-show="selected.archived">Archived doctor</div>
            </div>
            <button type="button" class="btn btn-sm btn-light flex-shrink-0" x-on:click="clear()" aria-label="Change referring doctor">
                <i class="ri-close-line" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Change</span>
            </button>
        </div>
    </template>

    {{-- Search --}}
    <div x-show="! selected">
        <div class="form-icon">
            <input type="text" id="{{ $id }}" x-ref="input" x-model="query" autocomplete="off"
                   x-on:focus="show()" x-on:input="show()"
                   x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
                   x-on:keydown.enter.prevent="enter()"
                   role="combobox" aria-autocomplete="list" :aria-expanded="open" aria-controls="{{ $id }}-list"
                   :aria-activedescendant="open && itemCount ? optionId(active) : null"
                   @class(['form-control form-control-icon', 'is-invalid' => $error])
                   placeholder="Search doctors, or type a new name">
            <i class="ri-search-2-line text-muted" aria-hidden="true"></i>
        </div>
        @if ($error) <div class="invalid-feedback d-block">{{ $error }}</div> @endif
        <div class="form-text">Leave empty for walk-in or self-referred clients.</div>
    </div>

    {{-- Results --}}
    <div x-show="open && ! selected" x-cloak class="dropdown-menu show w-100 p-0 shadow mt-1 overflow-hidden" style="max-height: 320px">
        <ul class="list-unstyled mb-0 overflow-auto" style="max-height: 260px" role="listbox" id="{{ $id }}-list" x-ref="list" aria-label="Doctors">
            <template x-for="(option, index) in matches" :key="option.id">
                <li role="option" :id="optionId(index)" :aria-selected="index === active" :data-active="index === active"
                    x-on:mousedown.prevent="choose(option)" x-on:mousemove="active = index"
                    class="dropdown-item d-block py-2" :class="{ 'active': index === active }" style="white-space: normal; cursor: pointer">
                    <div class="fw-medium" x-text="option.name"></div>
                    <div class="fs-12 opacity-75" x-show="option.details" x-text="option.details"></div>
                </li>
            </template>
            <li x-show="canAdd" role="option" :id="optionId(matches.length)" :aria-selected="active === matches.length" :data-active="active === matches.length"
                x-on:mousedown.prevent="add(false)" x-on:mousemove="active = matches.length"
                class="dropdown-item py-2 border-top" :class="{ 'active': active === matches.length }" style="cursor: pointer">
                <i class="ri-user-add-line me-1" aria-hidden="true"></i>Add “<span x-text="query.trim()"></span>” as a new doctor
                <span x-show="busy" class="spinner-border spinner-border-sm ms-1" role="status" aria-label="Adding"></span>
            </li>
            <li x-show="! matches.length && ! canAdd" class="px-3 py-3 text-muted fs-13">
                <span x-text="query.trim() ? 'No doctors match.' : 'No doctors yet. Type a name to add one.'"></span>
            </li>
        </ul>

        {{-- Quick add found look-alikes --}}
        <div x-show="similar.length" class="border-top p-3 bg-warning-subtle" role="alert">
            <div class="fw-semibold fs-13 mb-2"><i class="ri-error-warning-line me-1" aria-hidden="true"></i>Did you mean one of these?</div>
            <template x-for="option in similar" :key="'s' + option.id">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <div class="flex-grow-1 min-w-0 fs-13">
                        <span class="fw-medium" x-text="option.name"></span>
                        <div class="fs-12 opacity-75" x-show="option.details" x-text="option.details"></div>
                        <div class="fs-12" x-show="option.archived">Archived: restore under Lab settings › Referring doctors</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-light flex-shrink-0" x-show="! option.archived" x-on:mousedown.prevent="choose(option)">Use</button>
                </div>
            </template>
            <button type="button" class="btn btn-sm btn-outline-secondary" x-on:mousedown.prevent="add(true)" :disabled="busy">
                Add “<span x-text="query.trim()"></span>” anyway
            </button>
        </div>
        <div x-show="error" class="border-top px-3 py-2 text-danger fs-13" x-text="error" role="alert"></div>
    </div>
</div>
