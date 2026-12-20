@php($src = $ctx->asset($ctx->lab->logo_path))
@if ($src)
    <div class="r-fill" style="display:flex;align-items:center;justify-content:{{ ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$o['align']] }}">
        <img src="{{ $src }}" alt="{{ $ctx->lab->name }} logo" style="max-width:100%;max-height:100%;object-fit:contain">
    </div>
@elseif ($ctx->design)
    <div class="r-placeholder">Logo — upload it in Lab settings</div>
@endif
