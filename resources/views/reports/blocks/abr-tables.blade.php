@php
    // The quick test has no waves to list.
    $readings = array_filter($ctx->device->abr(), fn ($reading) => ! $reading->isQuick());
    $rows = max([1, ...array_map(fn ($reading) => count($reading->shown()), array_values($readings))]);
    // Both tables of a long test still fit on one page.
    $cell = min(5.6, max(3.2, ($block['h'] - 40) / 2 / $rows));
    $gaps = ['I–III' => ['I', 'III'], 'I–V' => ['I', 'V'], 'III–V' => ['III', 'V']];
    $ears = ['right' => 'Right', 'left' => 'Left'];
@endphp
@if ($readings === [])
    @if ($ctx->design)<div class="r-placeholder">ABR tables — hidden when not tested</div>@endif
@else
<div class="r-abr-tables" style="font-size:{{ $rows > 11 ? 6.4 : $o['font_size'] }}pt;--r-cell:{{ round($cell, 2) }}mm">
    <div class="r-grid-2" style="gap:4mm">
        @foreach ($ears as $ear => $earLabel)
            <div>
                <div class="r-chart-title r-{{ $ear }}">{{ $earLabel }}</div>
                @isset($readings[$ear])
                    <table class="r-table">
                        <tr><th rowspan="2">Level<br><span class="r-muted">dB nHL</span></th><th colspan="3">Wave (ms / µVpp)</th><th colspan="3">Interpeaks (ms)</th></tr>
                        <tr><th>I</th><th>III</th><th>V</th>@foreach ($gaps as $label => $pair)<th>{{ $label }}</th>@endforeach</tr>
                        @foreach ($readings[$ear]->shown() as $trace)
                            <tr>
                                <td>{{ $trace->level }}</td>
                                @foreach (['I', 'III', 'V'] as $wave)<td>{{ $trace->waveText($wave) }}</td>@endforeach
                                @foreach ($gaps as [$a, $b])<td>{{ ($gap = $trace->between($a, $b)) !== null ? number_format($gap, 2) : '' }}</td>@endforeach
                            </tr>
                        @endforeach
                    </table>
                @else
                    <div class="r-center r-muted">Not tested.</div>
                @endisset
            </div>
        @endforeach
    </div>
    <div class="r-grid-2" style="gap:4mm;margin-top:5mm">
        @foreach ($ears as $ear => $earLabel)
            <div>
                @isset($readings[$ear])
                    @php
                        $other = $readings[$ear === 'right' ? 'left' : 'right'] ?? null;
                    @endphp
                    <table class="r-table">
                        <tr><th rowspan="2">Level<br><span class="r-muted">dB nHL</span></th><th colspan="6">Interaural (ms)</th><th>White</th><th>Averages</th></tr>
                        <tr><th>I</th><th>III</th><th>V</th>@foreach ($gaps as $label => $pair)<th>{{ $label }}</th>@endforeach<th>Red</th><th>Noise</th></tr>
                        @foreach ($readings[$ear]->shown() as $trace)
                            @php
                                $opposite = $other?->atLevel($trace->level);
                                $difference = fn (?float $here, ?float $there) => $here !== null && $there !== null ? number_format(round($here - $there, 2) + 0, 2) : '';
                            @endphp
                            <tr>
                                <td>{{ $trace->level }}</td>
                                @foreach (['I', 'III', 'V'] as $wave)<td>{{ $difference($trace->ms($wave), $opposite?->ms($wave)) }}</td>@endforeach
                                @foreach ($gaps as [$a, $b])<td>{{ $difference($trace->between($a, $b), $opposite?->between($a, $b)) }}</td>@endforeach
                                <td class="r-two">{{ $trace->impedance(0) }}<br>{{ $trace->impedance(1) }}</td>
                                <td class="r-two">{{ $trace->frames() }}/{{ $trace->rejected() }}<br>{{ $trace->noise() }} nV</td>
                            </tr>
                        @endforeach
                    </table>
                @endisset
            </div>
        @endforeach
    </div>
</div>
@endif
