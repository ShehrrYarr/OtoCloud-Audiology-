@php
    use App\Charts\AudiogramChart;
    use App\Enums\Conduction;
    use App\Enums\CurveType;
    use App\Enums\Ear;

    $columns = [
        'Right' => [Ear::Right, Conduction::Air], 'Left' => [Ear::Left, Conduction::Air],
        'Bone R' => [Ear::Right, Conduction::Bone], 'Bone L' => [Ear::Left, Conduction::Bone],
        'FF1' => [Ear::FF1, Conduction::FreeField], 'FF2' => [Ear::FF2, Conduction::FreeField],
    ];
@endphp
<div class="r-fill" style="display:flex;align-items:center;justify-content:center;font-size:{{ $o['font_size'] }}pt">
    <table class="r-legend">
        <tr>
            <th></th>
            @foreach ($columns as $label => $c)<th colspan="2">{{ $label }}</th>@endforeach
        </tr>
        <tr>
            <th></th>
            @foreach ($columns as $c)<th class="r-muted" style="font-weight:400">H</th><th class="r-muted" style="font-weight:400">M</th>@endforeach
        </tr>
        @foreach ($o['rows'] as $row)
            @php($curve = CurveType::from($row))
            <tr>
                <th class="r-legend-row">{{ $row }}</th>
                @foreach ($columns as [$ear, $conduction])
                    @foreach ([false, true] as $masked)
                        <td @class(['r-ff' => $conduction === Conduction::FreeField])>
                            @if (! ($curve !== CurveType::HL && $conduction === Conduction::FreeField))
                                <svg viewBox="-10 -10 20 20" aria-hidden="true">{!! $ctx->ink()->finish(AudiogramChart::glyph($ear, $conduction, $curve, $masked)) !!}</svg>
                            @endif
                        </td>
                    @endforeach
                @endforeach
            </tr>
        @endforeach
    </table>
</div>
