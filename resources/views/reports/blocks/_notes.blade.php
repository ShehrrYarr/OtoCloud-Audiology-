@php($body = trim((string) $ctx->session?->{$field}))
@if ($body !== '')
    <div class="r-fill" style="font-size:{{ $o['font_size'] }}pt">
        @if ($o['title'] !== '')<div class="r-heading">{{ $o['title'] }}</div>@endif
        <div>{!! nl2br(e($body)) !!}</div>
    </div>
@elseif ($ctx->design)
    <div class="r-placeholder">{{ $o['title'] ?: $definition['label'] }} — from the session's {{ str_replace('_', ' ', $field) }}</div>
@endif
