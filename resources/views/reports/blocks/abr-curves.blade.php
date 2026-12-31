@php
    use App\Audiology\AbrNorms;
    use App\Charts\AbrChart;
    use App\DeviceTests\AbrReading;
    use App\Models\DeviceTest;

    $readings = $ctx->device->abr();
    // The drawing takes the shape of the space that is left for it, so its lettering keeps its size.
    $height = (int) round(460 * max(30, $block['h'] - 24) / 93);
@endphp
@if ($readings === [])
    @if ($ctx->design)<div class="r-placeholder">ABR curves — hidden when not tested</div>@endif
@else
<div class="r-grid-2 r-grid-fill" style="width:100%;height:100%;gap:4mm;font-size:{{ $o['font_size'] }}pt">
    @foreach (['right' => 'Right', 'left' => 'Left'] as $ear => $earLabel)
        @php
            $reading = $readings[$ear] ?? null;
        @endphp
        <div class="r-col r-frame">
            <div class="r-chart-title">{{ $earLabel }}</div>
            @if (! $reading)
                <div class="r-center r-muted" style="padding-top:20mm">Not tested.</div>
            @else
                <div class="r-test-box">{{ DeviceTest::TYPES[$reading->test->type] }} · {{ $reading->test->tested_at->format('d/m/Y g:i A') }}@if ($label = $reading->test->deviceLabel())<br>{{ $label }}@endif</div>
                <table class="r-facts">
                    <tr><td>Stimulus: <b>{{ AbrReading::STIMULI[$reading->stimulus()] ?? '—' }}</b></td><td>Polarity: <b>{{ $reading->polarity() ?? '—' }}</b></td></tr>
                    <tr><td>Rate: <b>{{ round($reading->rate(), 1) }} Hz</b></td><td>Averages: <b>{{ $reading->averages() }}</b></td></tr>
                    <tr><td colspan="2">@if ($reading->isQuick()) Result: <b>{{ DeviceTest::RESULTS[$reading->result()] ?? '—' }}</b> · @endif Dashed boxes: normal range, {{ mb_strtolower(AbrNorms::AGES[$reading->ageGroup()]) }}</td></tr>
                </table>
                <div class="r-grow">{!! $reading->shown() === [] ? '' : (new AbrChart($reading, ['height' => $height, 'ink' => $ctx->ink()]))->render() !!}</div>
            @endif
        </div>
    @endforeach
</div>
@endif
