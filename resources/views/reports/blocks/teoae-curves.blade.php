@php
    use App\Charts\TeoaeChart;
    use App\Models\DeviceTest;

    $tests = $ctx->device->printedByEar('oae');
    $height = (int) round(460 * max(30, min(100, $block['h'] - 38)) / 93);
@endphp
@if ($tests === [])
    @if ($ctx->design)<div class="r-placeholder">TEOAE curves — hidden when not tested</div>@endif
@else
<div class="r-grid-2" style="gap:4mm;font-size:{{ $o['font_size'] }}pt">
    @foreach (['right' => 'Right', 'left' => 'Left'] as $ear => $earLabel)
        @php
            $test = $tests[$ear] ?? null;
            $result = $test?->result();
        @endphp
        <div class="r-frame">
            <div class="r-chart-title">{{ $earLabel }}</div>
            @if (! $test)
                <div class="r-center r-muted" style="padding-top:20mm">Not tested.</div>
            @else
                <div class="r-test-box">TEOAE · {{ $test->tested_at->format('d/m/Y g:i A') }}@if ($label = $test->deviceLabel())<br>{{ $label }}@endif<br>Result: <b>{{ DeviceTest::RESULTS[$result] ?? '—' }}</b></div>
                <div class="r-chart" style="height:{{ round($height * 93 / 460, 1) }}mm;margin:2mm 0">{!! (new TeoaeChart($test, ['height' => $height, 'ink' => $ctx->ink()]))->render() !!}</div>
                <table class="r-facts">
                    <tr><td>Artefact: <b>{{ $test->payload_json['teoae']['artefact'] }} %</b></td><td>Stability: <b>{{ $test->payload_json['teoae']['stability'] }} %</b></td></tr>
                </table>
            @endif
        </div>
    @endforeach
</div>
@endif
