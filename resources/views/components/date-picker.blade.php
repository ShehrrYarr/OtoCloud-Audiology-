@props(['model', 'timepicker' => false, 'maxDate' => null, 'minDate' => null, 'id' => null, 'placeholder' => null, 'invalid' => false, 'live' => false])
{{-- Herozi Air Datepicker bound to a Livewire property (ISO value). --}}
<div wire:ignore
     x-data="datePicker({ value: $wire.entangle('{{ $model }}'){{ $live ? '.live' : '' }}, timepicker: @js((bool) $timepicker), maxDate: @js($maxDate), minDate: @js($minDate) })"
     {{ $attributes->class(['oto-date-picker']) }}>
    <div class="form-icon">
        <input x-ref="input" type="text" id="{{ $id ?? 'dp-'.str_replace('.', '-', $model) }}" readonly
               class="form-control form-control-icon bg-body"
               :class="{ 'is-invalid': @js((bool) $invalid) }"
               placeholder="{{ $placeholder ?? ($timepicker ? 'dd/mm/yyyy hh:mm' : 'dd/mm/yyyy') }}">
        <i class="ri-calendar-line text-muted"></i>
    </div>
</div>
