@php($s = $ctx->session)
<div class="r-fill r-plain" style="font-size:{{ $o['font_size'] }}pt;align-content:center">
    @if (in_array('date', $o['fields'], true))
        <span><span class="r-muted">Session</span> <strong>{{ $s?->session_datetime->format('d/m/Y H:i') ?? '—' }}</strong></span>
    @endif
    @if (in_array('examiner', $o['fields'], true))
        <span><span class="r-muted">Examiner</span> <strong>{{ $s?->examiner_name ?: '—' }}</strong></span>
    @endif
    @if (in_array('protocol', $o['fields'], true))
        <span><span class="r-muted">Protocol</span> <strong>{{ $s?->protocol_name ?? '—' }}</strong></span>
    @endif
</div>
