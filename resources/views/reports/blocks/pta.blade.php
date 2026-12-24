@php
    use App\Audiology\HearingLossGrade;
    use App\Enums\Ear;
    use App\Enums\HearingScale;
    $scale = HearingScale::resolve($o['scale'] ?? 'lab', $ctx->lab);
    $ears = ['Right' => HearingLossGrade::forEar($ctx->points, Ear::Right, $scale), 'Left' => HearingLossGrade::forEar($ctx->points, Ear::Left, $scale)];
@endphp
<div class="r-fill" style="display:flex;align-items:center;justify-content:space-around;font-size:{{ $o['font_size'] }}pt">
    @foreach ($ears as $label => $pta)
        <span class="{{ $label === 'Right' ? 'r-right' : 'r-left' }}">
            <strong>{{ $label }}</strong>:
            <span style="color:var(--r-text)">{{ $pta['pta'] !== null ? 'PTA '.$pta['pta'].' dB HL — '.$pta['grade'].' ('.$pta['scale'].')' : 'PTA not available' }}</span>
        </span>
    @endforeach
</div>
