@php
    use App\Audiology\HearingLossGrade;
    use App\Charts\AudiogramChart;
    use App\Enums\Ear;
    use App\Enums\HearingScale;

    $scale = HearingScale::resolve($o['scale'] ?? 'lab', $ctx->lab);

    $sessionHf = (bool) ($ctx->session?->counseling_overlays_json['hf'] ?? $ctx->points->contains(fn ($p) => $p->frequency_hz > 8000));
    $chart = new AudiogramChart($o['ear'], $ctx->points, [
        'hf' => match ($o['hf']) { 'hf' => true, 'standard' => false, default => $sessionHf },
        'overlays' => $o['overlays'],
        'hide_unmasked' => $o['hide_unmasked'],
        'offset_bone' => $o['offset_bone'],
        'ink' => $ctx->ink(),
        'scale' => $scale,
        'id' => 'r'.$block['id'].\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(5)),
    ]);
    // A long degree gets its own line, for both ears, so that the graphs stay the same height.
    $long = collect([Ear::Right, Ear::Left])->contains(fn (Ear $ear) => mb_strlen((string) HearingLossGrade::forEar($ctx->points, $ear, $scale)['label']) > 45);
    $pta = $o['show_pta'] ? HearingLossGrade::forEar($ctx->points, $o['ear'] === 'right' ? Ear::Right : Ear::Left, $scale) : null;
@endphp
<div class="r-col r-frame">
    @if ($o['show_title'])
        <div class="r-chart-title">{{ $o['ear'] === 'right' ? 'Right/FF1' : 'Left/FF2' }}</div>
    @endif
    <div class="r-grow">{!! $chart->render() !!}</div>
    @if ($pta)
        <div class="r-center" style="font-size:8pt;margin-top:0.5mm">
            @if ($pta['pta'] !== null)
                PTA <strong>{{ $pta['pta'] }} dB HL</strong>{!! $long ? '<br>' : ' · ' !!}{{ $pta['label'] }}
            @else
                <span class="r-muted">PTA: not enough thresholds</span>{!! $long ? '<br>&nbsp;' : '' !!}
            @endif
        </div>
    @endif
</div>
