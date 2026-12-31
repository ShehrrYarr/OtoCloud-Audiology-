@php($date = $o['source'] === 'print' ? \App\Support\ClinicClock::now() : $ctx->session?->session_datetime)
<div class="r-fill" style="font-size:{{ $o['font_size'] }}pt;text-align:{{ $o['align'] }}">
    @if ($o['label'] !== '')<span class="r-muted">{{ $o['label'] }}:</span>@endif
    <strong>{{ $date?->format($o['format'] === 'long' ? 'l, F j, Y' : 'd/m/Y') ?? ($ctx->design ? 'dd/mm/yyyy' : '') }}</strong>
</div>
