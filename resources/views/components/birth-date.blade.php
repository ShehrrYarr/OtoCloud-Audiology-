@props(['model', 'id'])
{{-- Birth date typed as dd/mm/yyyy, with the age beside it (resources/js/components/birth-date.js). ISO value. --}}
<div wire:ignore
     x-data="birthDate({ value: $wire.entangle('{{ $model }}'), today: @js(\App\Support\ClinicClock::today()) })"
     :class="{ 'has-problem': problem }"
     {{ $attributes->class(['oto-date-picker oto-birth-date']) }}>
    <div class="input-group">
        <input type="text" id="{{ $id }}" class="form-control" :class="{ 'is-invalid': problem }"
               inputmode="numeric" autocomplete="off" maxlength="10" placeholder="dd/mm/yyyy" aria-required="true"
               :value="text" x-on:input="typed($event)" x-on:change="check()">
        <span class="input-group-text fs-12 px-2" x-show="age" x-text="age" aria-live="polite" style="display: none"></span>
    </div>
    <template x-if="problem"><div class="invalid-feedback d-block" x-text="problem"></div></template>
</div>
