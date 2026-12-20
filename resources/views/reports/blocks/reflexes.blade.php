@php
    use App\Models\AcousticReflex;
    $reflexes = $ctx->reflexes->keyBy(fn ($r) => "{$r->ear}.{$r->mode}.{$r->frequency_hz}");
@endphp
@if ($reflexes->isNotEmpty())
    <table class="r-table" style="font-size:{{ $o['font_size'] }}pt">
        <tr>
            <th class="r-rowhead">Reflexes (dB HL)</th><th>Stimulus</th>
            @foreach (AcousticReflex::FREQUENCIES as $f)<th>{{ $f >= 1000 ? ($f / 1000).' kHz' : $f.' Hz' }}</th>@endforeach
        </tr>
        @foreach (['right', 'left'] as $ear)
            @foreach (['ipsi' => 'Ipsi', 'contra' => 'Contra'] as $mode => $label)
                <tr>
                    @if ($loop->first)<td class="r-rowhead r-{{ $ear }}" rowspan="2">{{ ucfirst($ear) }} probe</td>@endif
                    <td>{{ $label }}</td>
                    @foreach (AcousticReflex::FREQUENCIES as $f)
                        @php($r = $reflexes->get("{$ear}.{$mode}.{$f}"))
                        <td>{{ $r ? ($r->absent ? 'NR' : $r->threshold_db) : '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        @endforeach
    </table>
@elseif ($ctx->design)
    <div class="r-placeholder">Acoustic reflex table</div>
@endif
