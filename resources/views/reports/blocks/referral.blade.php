@php
    $doctor = $ctx->patient?->referringDoctor;
    $details = $doctor ? collect([
        in_array('specialty', $o['show'], true) ? $doctor->specialty : null,
        in_array('hospital', $o['show'], true) ? $doctor->hospital : null,
        in_array('city', $o['show'], true) ? $doctor->city : null,
    ])->filter()->implode(', ') : '';
@endphp
@if ($doctor || $ctx->design || ! $o['hide_if_empty'])
    <div class="r-fill r-plain" style="font-size:{{ $o['font_size'] }}pt;align-content:center">
        <span class="r-muted">{{ $o['label'] }}:</span>
        <strong>{{ $doctor?->name ?? ($ctx->design ? 'Dr. … (the client\'s referring doctor)' : '—') }}</strong>
        @if ($details)<span class="r-muted">{{ $details }}</span>@endif
    </div>
@endif
