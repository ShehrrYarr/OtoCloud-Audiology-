@php
    use App\Charts\TympanogramChart;

    $probe = (int) $o['probe'];
    $record = $ctx->tymp($o['ear'], $probe);
    $type = $record?->type();
    $chart = new TympanogramChart($o['ear'], $record, [
        'normative_box' => $o['normative_box'] && $probe === 226,
        'ink' => $ctx->ink(),
        'id' => 't'.$block['id'].\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(5)),
    ]);
@endphp
<div class="r-col r-frame">
    @if ($o['show_title'])
        <div class="r-chart-title">Tymp {{ $probe }} Hz {{ ucfirst($o['ear']) }}</div>
    @endif
    <div class="r-grow">{!! $chart->render() !!}</div>
    @if ($o['show_values'])
        <div class="r-values">
            @foreach (['Volume' => [$record?->volume_ml, 'ml'], 'Pressure' => [$record?->pressure_dapa, 'daPa'], 'Compliance' => [$record?->compliance_ml, 'ml'], 'Gradient' => [$record?->gradient_dapa, 'daPa'], 'Type' => [$type, '']] as $label => [$value, $unit])
                <div>{{ $label }}: <b>{{ $value === null ? '—' : trim("{$value} {$unit}") }}</b></div>
            @endforeach
        </div>
    @endif
</div>
