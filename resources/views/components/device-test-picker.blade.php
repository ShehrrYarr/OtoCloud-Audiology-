@props(['tests', 'printed', 'ear'])
{{-- Which of an ear's tests is shown and printed. --}}
<select class="form-select form-select-sm w-auto ms-auto" aria-label="Test to print for the {{ $ear }} ear" x-on:change="$wire.choose('{{ $ear }}', $event.target.value)">
    @foreach ($tests as $test)
        <option value="{{ $test->id }}" @selected($printed?->is($test)) wire:key="pick-{{ $test->id }}">{{ \App\Models\DeviceTest::TYPES[$test->type] }} · {{ $test->tested_at->format('d/m/Y g:i A') }}{{ $loop->first && $tests->count() > 1 ? ' · latest' : '' }}</option>
    @endforeach
    <option value="" @selected(! $printed)>Don't print this ear</option>
</select>
