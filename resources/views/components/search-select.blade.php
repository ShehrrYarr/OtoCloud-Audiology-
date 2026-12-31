@props(['model', 'options', 'id', 'label' => null, 'ariaLabel' => null, 'search' => 'Search…'])
{{--
    Herozi's searchable dropdown (resources/js/components/search-select.js), live-bound to a Livewire property.
    options: value => text, in the order shown. label: the id of the <label>, or give aria-label.
    The key follows the options, so a changed list is built anew.
--}}
<div wire:ignore wire:key="{{ $id }}-{{ md5(json_encode($options)) }}"
     x-data="searchSelect({ value: $wire.entangle(@js($model)).live, search: @js($search), label: @js($label ?? '') })"
     {{ $attributes->class(['oto-search-select']) }}>
    <select x-ref="select" id="{{ $id }}" class="form-select" @if ($ariaLabel) aria-label="{{ $ariaLabel }}" @endif>
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
</div>
