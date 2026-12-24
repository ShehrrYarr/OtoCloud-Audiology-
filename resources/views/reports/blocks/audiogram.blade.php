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
        'tinted' => $o['tinted'],
        'scale' => $scale,
        'id' => 'r'.$block['id'].\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(5)),
    ]);
    $pta = $o['show_pta'] ? HearingLossGrade::forEar($ctx->points, $o['ear'] === 'right' ? Ear::Right : Ear::Left, $scale) : null;
@endphp
<div class="r-col">
    @if ($o['show_title'])
        <div class="r-chart-title {{ $o['ear'] === 'right' ? 'r-right' : 'r-left' }}">{{ $o['ear'] === 'right' ? 'Right/FF1' : 'Left/FF2' }}</div>
    @endif
    <div class="r-grow">{!! $chart->render() !!}</div>
    @if ($pta)
        <div class="r-center" style="font-size:8pt;margin-top:0.5mm">
            @if ($pta['pta'] !== null)
                PTA <strong>{{ $pta['pta'] }} dB HL</strong> · {{ $pta['grade'] }} ({{ $pta['scale'] }})
            @else
                <span class="r-muted">PTA: not enough thresholds</span>
            @endif
        </div>
    @endif
</div>
