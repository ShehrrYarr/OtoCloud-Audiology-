@php
    $p = $ctx->patient;
    $date = $ctx->session?->session_datetime;
    $age = $name = null;
    if ($p) {
        // Age on the day of the test, in months for babies.
        $months = $p->birth_date ? (int) $p->birth_date->diffInMonths($date ?? now()) : null;
        $age = $months === null ? null : ($months < 24 ? $months.'m' : intdiv($months, 12).'y');
        // Adults get a title, unless the name was typed with one.
        $title = $months >= 18 * 12 ? ['male' => 'Mr. ', 'female' => 'Ms. '][$p->gender?->value] ?? '' : '';
        $name = (preg_match('/^(mr|mrs|ms|miss|dr|prof|engr)\b/i', $p->full_name) ? '' : $title).$p->full_name;
    }
    $code = $ctx->lab->code;
    $number = $p ? ($code && ! str_contains($p->person_id, $code) ? $code.'-'.$p->person_id : $p->person_id) : null;
    $doctor = $p?->referringDoctor;
@endphp
<table class="r-patient" style="font-size:{{ $o['font_size'] }}pt">
    <tr><td><span>Name:</span> {{ $name ?? '—' }}</td><td class="r-patient-right"><span>Date:</span> {{ $date?->format('d-F-Y') ?? '—' }}</td></tr>
    <tr><td><span>Age/Sex:</span> {{ collect([$age, $p?->gender?->label()])->filter()->implode('/') ?: '—' }}</td><td class="r-patient-right"><span>No.</span> {{ $number ?? '—' }}</td></tr>
    @if ($doctor)
        <tr class="r-patient-ref"><td colspan="2"><span>Referred by:</span> {{ $doctor->name }}</td></tr>
    @endif
</table>
