@props(['frame', 'lab', 'width' => 320, 'gap' => 22])
{{-- A small picture of a header and footer, drawn by the code that prints them. Include reports.partials.frame-styles once on the page. --}}
@php
    $mm = 96 / 25.4;
    $paper = (float) $frame['w'];
    $height = $frame['header']['h'] + $gap + $frame['footer']['h'];
    $scale = $width / ($paper * $mm);
@endphp
<div {{ $attributes->class('oto-frame-thumb') }} style="width:{{ $width }}px;height:{{ round($height * $mm * $scale) }}px" aria-hidden="true">
    <div style="position:relative;width:{{ $paper }}mm;height:{{ $height }}mm;transform:scale({{ round($scale, 4) }});transform-origin:0 0">
        {!! \App\Reports\Frame\Renderer::page($frame, \App\Reports\ReportContext::blank($lab), $paper) !!}
        <div class="oto-frame-gap" style="top:{{ $frame['header']['h'] }}mm;height:{{ $gap }}mm"></div>
    </div>
</div>
