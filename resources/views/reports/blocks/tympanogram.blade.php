@php
    use App\Audiology\Jerger;
    use App\Charts\TympanogramChart;

    $probe = (int) $o['probe'];
    $record = $ctx->tymp($o['ear'], $probe);
    $type = $record ? ($record->jerger_type ?: Jerger::classify($record->pressure_dapa, $record->compliance_ml !== null ? (float) $record->compliance_ml : null, $probe)) : null;
    $chart = new TympanogramChart($o['ear'], $record, [
        'normative_box' => $o['normative_box'] && $probe === 226,
        'tinted' => $o['tinted'],
        'id' => 't'.$block['id'].\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(5)),
    ]);
@endphp
<div class="r-col">
    @if ($o['show_title'])
        <div class="r-chart-title {{ $o['ear'] === 'right' ? 'r-right' : 'r-left' }}">{{ ucfirst($o['ear']) }} · Tymp {{ $probe }} Hz</div>
    @endif
    <div class="r-grow">{!! $chart->render() !!}</div>
    @if ($o['show_values'])
        <table class="r-table" style="font-size:7.5pt;margin-top:0.8mm">
            <tr><th>Volume</th><th>Pressure</th><th>Compliance</th><th>Gradient</th><th>Type</th></tr>
            <tr>
                <td>{{ $record?->volume_ml !== null ? $record->volume_ml.' ml' : '—' }}</td>
                <td>{{ $record?->pressure_dapa !== null ? $record->pressure_dapa.' daPa' : '—' }}</td>
                <td>{{ $record?->compliance_ml !== null ? $record->compliance_ml.' ml' : '—' }}</td>
                <td>{{ $record?->gradient_dapa !== null ? $record->gradient_dapa.' daPa' : '—' }}</td>
                <td><strong>{{ $type ?? '—' }}</strong></td>
            </tr>
        </table>
    @endif
</div>
