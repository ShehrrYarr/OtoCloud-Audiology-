@php
    use App\Charts\TympanogramChart;

    $probe = (int) $o['probe'];
    $record = $ctx->tymp($o['ear'], $probe);
    $age = $ctx->session?->patientAge();
    $type = $record?->type($age);
    // What the title, the three lines of values and the frame leave for the graph, in mm.
    $height = $block['h'] - 3.3 - ($o['show_title'] ? 5.5 : 0) - ($o['show_values'] ? 13 : 0);
    $chart = new TympanogramChart($o['ear'], $record, [
        'normative_box' => $o['normative_box'] && $probe === 226,
        'age' => $age,
        'ink' => $ctx->ink(),
        'aspect' => ($block['w'] - 3.6) / max(1, $height),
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
                <div @class(['r-last' => $label === 'Type'])>{{ $label }}: <b>{{ $value === null ? '—' : trim("{$value} {$unit}") }}</b></div>
            @endforeach
        </div>
    @endif
</div>
