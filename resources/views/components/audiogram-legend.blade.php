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
    $rows = ['HL' => CurveType::HL, 'MCL' => CurveType::MCL, 'UCL' => CurveType::UCL];
@endphp
{{-- HL / MCL / UCL symbol legend; H = unmasked, M = masked (Diagnostic Suite print layout). --}}
<div {{ $attributes->class(['oto-legend card mb-0']) }}>
    <div class="card-body p-3 overflow-auto">
        <table class="mb-0 mx-auto text-center fs-12">
            <thead>
                <tr>
                    <th></th>
                    @foreach ($columns as $label => $c)
                        <th colspan="2" class="px-2 fw-semibold">{{ $label }}</th>
                    @endforeach
                </tr>
                <tr>
                    <th></th>
                    @foreach ($columns as $c)
                        <th class="text-muted fw-normal">H</th><th class="text-muted fw-normal">M</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $rowLabel => $curve)
                    <tr>
                        <th class="pe-2 text-start fw-semibold">{{ $rowLabel }}</th>
                        @foreach ($columns as [$ear, $conduction])
                            @foreach ([false, true] as $masked)
                                <td class="px-1">
                                    @if (! ($curve !== CurveType::HL && $conduction === Conduction::FreeField))
                                        <svg width="24" height="24" viewBox="-12 -12 24 24" aria-hidden="true">{!! AudiogramChart::glyph($ear, $conduction, $curve, $masked) !!}</svg>
                                    @endif
                                </td>
                            @endforeach
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
