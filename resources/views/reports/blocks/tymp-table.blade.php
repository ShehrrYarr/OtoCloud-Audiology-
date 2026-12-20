@php
    use App\Audiology\Jerger;
    $probe = (int) $o['probe'];
    $records = ['right' => $ctx->tymp('right', $probe), 'left' => $ctx->tymp('left', $probe)];
@endphp
@if (array_filter($records))
    <table class="r-table" style="font-size:{{ $o['font_size'] }}pt">
        <tr><th class="r-rowhead">{{ $probe }} Hz</th><th>Volume (ml)</th><th>Pressure (daPa)</th><th>Compliance (ml)</th><th>Gradient (daPa)</th><th>Type</th></tr>
        @foreach ($records as $ear => $r)
            <tr>
                <td class="r-rowhead r-{{ $ear }}">{{ ucfirst($ear) }}</td>
                <td>{{ $r?->volume_ml ?? '—' }}</td>
                <td>{{ $r?->pressure_dapa ?? '—' }}</td>
                <td>{{ $r?->compliance_ml ?? '—' }}</td>
                <td>{{ $r?->gradient_dapa ?? '—' }}</td>
                <td><strong>{{ $r ? ($r->jerger_type ?: Jerger::classify($r->pressure_dapa, $r->compliance_ml !== null ? (float) $r->compliance_ml : null, $probe) ?? '—') : '—' }}</strong></td>
            </tr>
        @endforeach
    </table>
@elseif ($ctx->design)
    <div class="r-placeholder">Tymp values — {{ $probe }} Hz</div>
@endif
