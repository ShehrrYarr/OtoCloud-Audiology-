@php
    use App\Audiology\HearingLossGrade;
    use App\Enums\Ear;
    $ears = ['Right' => HearingLossGrade::forEar($ctx->points, Ear::Right), 'Left' => HearingLossGrade::forEar($ctx->points, Ear::Left)];
@endphp
<div class="r-fill" style="display:flex;align-items:center;justify-content:space-around;font-size:{{ $o['font_size'] }}pt">
    @foreach ($ears as $label => $pta)
        <span class="{{ $label === 'Right' ? 'r-right' : 'r-left' }}">
            <strong>{{ $label }}</strong>:
            <span style="color:var(--r-text)">{{ $pta['pta'] !== null ? 'PTA '.$pta['pta'].' dB HL — '.$pta['grade'].' (WHO)' : 'PTA not available' }}</span>
        </span>
    @endforeach
</div>
