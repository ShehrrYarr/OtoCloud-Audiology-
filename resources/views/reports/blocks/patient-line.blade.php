@php
    $p = $ctx->patient;
    $date = $ctx->session?->session_datetime;
    $age = null;
    if ($p?->birth_date) {
        // Age on the day of the test, in months for babies.
        $months = (int) $p->birth_date->diffInMonths($date ?? now());
        $age = $months < 24 ? $months.'m' : intdiv($months, 12).'y';
    }
    $code = $ctx->lab->code;
    $number = $p ? ($code && ! str_contains($p->person_id, $code) ? $code.'-'.$p->person_id : $p->person_id) : null;
    $doctor = $p?->referringDoctor;
@endphp
<table class="r-patient" style="font-size:{{ $o['font_size'] }}pt">
    <tr><td><span>Name:</span> {{ $p?->full_name ?? '—' }}</td><td class="r-patient-right"><span>Date:</span> {{ $date?->format('d-F-Y') ?? '—' }}</td></tr>
    <tr><td><span>Age/Sex:</span> {{ collect([$age, $p?->gender?->label()])->filter()->implode('/') ?: '—' }}</td><td class="r-patient-right"><span>No.</span> {{ $number ?? '—' }}</td></tr>
    @if ($doctor)
        <tr><td colspan="2" class="r-patient-ref"><span>Referred by:</span> {{ $doctor->name }}</td></tr>
    @endif
</table>
