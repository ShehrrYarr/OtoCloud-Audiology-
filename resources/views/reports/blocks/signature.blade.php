@php
    $signature = $o['show_signature'] ? $ctx->asset($ctx->lab->signature_path) : null;
    $stamp = $o['show_stamp'] ? $ctx->asset($ctx->setting('reports.stamp_path')) : null;
    $name = $ctx->setting('reports.signatory_name') ?: $ctx->session?->examiner_name;
    $title = $ctx->setting('reports.signatory_title');
@endphp
<div class="r-col" style="font-size:{{ $o['font_size'] }}pt;text-align:center">
    <div class="r-grow" style="gap:2mm">
        @if ($signature)<img src="{{ $signature }}" alt="Signature" style="max-height:100%;max-width:60%;object-fit:contain">@endif
        @if ($stamp)<img src="{{ $stamp }}" alt="Stamp" style="max-height:100%;max-width:45%;object-fit:contain;opacity:0.9">@endif
        @if (! $signature && ! $stamp && $ctx->design)<span class="r-muted">Signature / stamp images: Lab settings</span>@endif
    </div>
    <div style="border-top:0.3mm solid #6b7280;padding-top:0.6mm">
        @if ($o['show_name'] && $name)<div style="font-weight:700">{{ $name }}</div>@endif
        <div class="r-muted">{{ collect([$o['label'], $title])->filter()->implode(' · ') }}</div>
    </div>
</div>
