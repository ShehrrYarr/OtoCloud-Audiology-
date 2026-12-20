@php
    use App\Models\AudiogramPoint;

    $points = $ctx->points->filter(fn ($p) => $p->curve_type->value === $o['curve']);
    $frequencies = collect(AudiogramPoint::FREQUENCIES)
        ->concat($points->pluck('frequency_hz')->filter(fn ($f) => $f > 8000))
        ->unique()->sort()->values();
    $rows = [
        ['Right air', 'right', 'air', false], ['Right air (M)', 'right', 'air', true],
        ['Right bone', 'right', 'bone', false], ['Right bone (M)', 'right', 'bone', true],
        ['Left air', 'left', 'air', false], ['Left air (M)', 'left', 'air', true],
        ['Left bone', 'left', 'bone', false], ['Left bone (M)', 'left', 'bone', true],
        ['FF1', 'ff1', 'free_field', false], ['FF2', 'ff2', 'free_field', false],
    ];
    $cell = fn ($ear, $conduction, $masked, $f) => $points->first(fn ($p) => $p->ear->value === $ear && $p->conduction->value === $conduction && $p->masked === $masked && $p->frequency_hz === $f);
    $rows = array_filter($rows, fn ($r) => $points->contains(fn ($p) => $p->ear->value === $r[1] && $p->conduction->value === $r[2] && $p->masked === $r[3]));
@endphp
@if ($rows !== [])
    <table class="r-table" style="font-size:{{ $o['font_size'] }}pt">
        <tr>
            <th class="r-rowhead">{{ $o['curve'] === 'tinnitus' ? 'Tinnitus' : $o['curve'] }} (dB HL)</th>
            @foreach ($frequencies as $f)<th>{{ $f >= 1000 ? rtrim(rtrim(number_format($f / 1000, 2), '0'), '.').'k' : $f }}</th>@endforeach
        </tr>
        @foreach ($rows as [$label, $ear, $conduction, $masked])
            <tr>
                <td class="r-rowhead {{ in_array($ear, ['right', 'ff1']) ? 'r-right' : 'r-left' }}">{{ $label }}</td>
                @foreach ($frequencies as $f)
                    @php($p = $cell($ear, $conduction, $masked, $f))
                    <td>{{ $p ? $p->db_hl.($p->no_response ? ' NR' : '') : '' }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
@elseif ($ctx->design)
    <div class="r-placeholder">Audiogram table — {{ $o['curve'] }} thresholds of the session</div>
@endif
