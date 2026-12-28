@props(['model', 'id'])
{{-- Birth date: typed as dd/mm/yyyy, or picked year → month → day (resources/js/components/birth-date.js). ISO value. --}}
<div wire:ignore
     x-data="birthDate({ value: $wire.entangle('{{ $model }}'), today: @js(now()->format('Y-m-d')) })"
     x-on:click.outside="close()" x-on:focusout="left($event)"
     x-on:keydown.escape="if (open) { $event.stopPropagation(); close(true) }"
     :class="{ 'has-problem': problem }"
     {{ $attributes->class(['oto-date-picker oto-birth-date position-relative']) }}>
    <div class="input-group" x-ref="field">
        <input x-ref="input" type="text" id="{{ $id }}" class="form-control" :class="{ 'is-invalid': problem }"
               inputmode="numeric" autocomplete="off" maxlength="10" placeholder="dd/mm/yyyy" aria-required="true"
               :value="text" x-on:input="typed($event)" x-on:change="check()"
               x-on:pointerdown="if ($event.pointerType === 'mouse') openPicker()"
               x-on:keydown.arrow-down.prevent="openPicker(true)">
        <span class="input-group-text fs-12 px-2" x-show="age" x-text="age" aria-live="polite" style="display: none"></span>
        <button type="button" class="btn btn-light border px-2" title="Pick year, month, day"
                x-on:click="open ? close() : openPicker(true)" :aria-expanded="open" aria-haspopup="dialog">
            <i class="ri-calendar-line" aria-hidden="true"></i><span class="visually-hidden">Pick the birth date</span>
        </button>
    </div>
    <template x-if="problem"><div class="invalid-feedback d-block" x-text="problem"></div></template>

    <div x-ref="panel" hidden :hidden="! open" class="oto-birth-panel card shadow-lg mb-0"
         role="dialog" aria-label="Pick the birth date">
        <div class="oto-birth-steps" role="group" aria-label="Steps">
            <button type="button" x-on:click="goTo('year')" :aria-current="step === 'year' ? 'step' : null">
                <small>Year</small><span x-text="year ?? '–'"></span>
            </button>
            <button type="button" x-on:click="goTo('month')" :disabled="! year" :aria-current="step === 'month' ? 'step' : null">
                <small>Month</small><span x-text="monthName || '–'"></span>
            </button>
            <button type="button" x-on:click="goTo('day')" :disabled="! year || ! month" :aria-current="step === 'day' ? 'step' : null">
                <small>Day</small><span x-text="day ?? '–'"></span>
            </button>
        </div>
        <div class="oto-birth-body" :data-step="step">
            <div class="oto-birth-decades" aria-hidden="true">
                <template x-for="decade in decades()" :key="decade"><span x-text="decade + 's'"></span></template>
            </div>
            <div class="flex-grow-1">
                <div class="oto-birth-weekdays" aria-hidden="true">
                    <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
                </div>
                <div class="oto-birth-grid" x-ref="grid" x-html="gridHtml" x-on:click="pick($event)" x-on:keydown="move($event)"></div>
            </div>
        </div>
    </div>
</div>
