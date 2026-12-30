@props(['test', 'what'])
{{-- Pass comes from the device; anything else is chosen here before it prints. --}}
@php
    $result = $test->result();
    $device = $test->deviceResult();
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <span class="fs-13 fw-semibold">{{ $what }} result</span>
    <div class="btn-group btn-group-sm" role="group" aria-label="{{ $what }} result, {{ $test->ear }} ear">
        @foreach (\App\Models\DeviceTest::RESULTS as $value => $label)
            <button type="button" wire:click="result({{ $test->id }}, '{{ $value }}')" aria-pressed="{{ $result === $value ? 'true' : 'false' }}" wire:key="res-{{ $test->id }}-{{ $value }}"
                    @class(['btn', 'btn-outline-secondary' => $result !== $value, 'btn-success' => $result === $value && $value === 'pass', 'btn-danger' => $result === $value && $value === 'refer', 'btn-secondary' => $result === $value && $value === 'incomplete'])>{{ $label }}</button>
        @endforeach
    </div>
    @if (! $result)
        <span class="fs-12 text-warning-emphasis">{{ $device ? 'The Sentiero says '.\App\Models\DeviceTest::RESULTS[$device].'. Please confirm.' : 'Please choose. Nothing is printed until you do.' }}</span>
    @elseif ($device && $device !== $result)
        <span class="fs-12 text-muted">The Sentiero says {{ \App\Models\DeviceTest::RESULTS[$device] }}.</span>
    @endif
</div>
