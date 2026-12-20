@php($src = $ctx->asset($o['path']))
@if ($src)
    <img src="{{ $src }}" alt="" class="r-fill" style="object-fit:{{ $o['fit'] }}">
@elseif ($ctx->design)
    <div class="r-placeholder">Image — choose a picture in the block properties</div>
@endif
