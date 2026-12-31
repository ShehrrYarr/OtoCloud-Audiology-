@php
    use App\Charts\XYChart;
    use App\Diagnostics\Calculations;
    use App\Diagnostics\Catalog;

    $key = $block['type'];
    $module = Catalog::get($key);
    $data = $ctx->module($key);
    // The video block prints the Otoscopic tab's findings with the pictures.
    $findings = $key === 'video_otoscopy' ? array_filter(array_map(fn ($ear) => Catalog::otoscopyText($ctx->module('otoscopy'), $ear), ['right' => 'right', 'left' => 'left'])) : [];
    $title = $findings !== [] && empty($data['images']) ? Catalog::get('otoscopy')['label'] : $module['label'];
    $chartType = $module['chart'] ?? null;
    $view = $o['view'] ?? 'table';
    $ears = ($o['ear'] ?? 'both') === 'both' ? Catalog::EARS : [$o['ear'] => Catalog::EARS[$o['ear']]];
    $chartSection = ['speech' => 'points', 'dpgram' => 'bands', 'rem' => 'curves'][$chartType] ?? null;
    $showChart = $chartType && in_array($view, ['chart', 'both'], true);

    $format = function (array $input, $value) {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        return match ($input['type']) {
            'select' => $input['options'][(string) $value] ?? $value,
            'checks' => implode(', ', array_intersect_key($input['options'], array_flip((array) $value))),
            default => is_float($value) ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') : $value,
        };
    };
    $cellValue = fn (array $column, array $row) => $column['type'] === 'computed' ? Calculations::compute($column['compute'], $row, $data) : $format($column, $row[$column['key']] ?? null);
    $rowHasData = fn (array $row) => collect($row)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $resultClass = fn ($v) => in_array($v, ['Pass', 'Yes', 'Positive'], true) ? 'r-pass' : (in_array($v, ['Refer', 'No'], true) ? 'r-refer' : '');
@endphp

@if ($data === [] && $findings === [] && ! $ctx->design && $o['hide_if_empty'])
    {{-- not tested: nothing printed --}}
@elseif ($data === [] && $findings === [])
    @if ($ctx->design)
        <div class="r-placeholder">{{ $module['label'] }} — {{ $o['hide_if_empty'] ? 'hidden when not tested' : 'Not tested' }}</div>
    @else
        <div class="r-fill" style="font-size:{{ $o['font_size'] }}pt">
            @if ($o['show_title'])<div class="r-heading">{{ $module['label'] }}</div>@endif
            <span class="r-muted">Not tested.</span>
        </div>
    @endif
@else
    <div class="r-col" style="font-size:{{ $o['font_size'] }}pt">
        @if ($o['show_title'])<div class="r-heading">{{ $title }}</div>@endif

        {{-- Scalar fields as a compact line --}}
        @php($scalars = collect($module['sections'])->where('type', 'fields')->flatMap(fn ($s) => $s['fields']))
        @php($inline = $scalars->reject(fn ($f) => $f['type'] === 'textarea')->map(fn ($f) => [$f, $f['type'] === 'computed' ? Calculations::compute($f['compute'], $data, $data) : $format($f, $data[$f['key']] ?? null)])->filter(fn ($pair) => $pair[1] !== null))
        @if ($inline->isNotEmpty())
            <div class="r-plain" style="margin-bottom:0.8mm">
                @foreach ($inline as [$f, $value])
                    <span><span class="r-muted">{{ $f['label'] }}:</span> <strong>{{ $value }}</strong>{{ ! empty($f['unit']) && $f['type'] !== 'select' ? ' '.$f['unit'] : '' }}</span>
                @endforeach
            </div>
        @endif

        @foreach (Calculations::summary($key, $data) as [$label, $value])
            <div style="margin-bottom:0.6mm"><span class="r-muted">{{ $label }}:</span> <strong>{{ $value }}</strong></div>
        @endforeach

        {{-- Charts --}}
        @if ($showChart)
            {{-- Tables keep their natural height; the chart takes whatever height is left in the block. --}}
            <div class="r-grow" style="margin-bottom:1mm">
                @if ($chartType === 'speech')
                    {!! XYChart::speech($data)->forPaper($ctx->ink())->render() !!}
                @else
                    <div class="r-grid-2 r-grid-fill" style="width:100%;height:100%;{{ count($ears) > 1 ? '' : 'grid-template-columns:1fr' }}">
                        @foreach ($ears as $ear => $earLabel)
                            <div class="r-col">
                                <div class="r-center r-{{ $ear }}" style="font-weight:700">{{ $earLabel }}</div>
                                <div class="r-grow">{!! $chartType === 'dpgram' ? XYChart::dpgram($data, $ear)->forPaper($ctx->ink())->render() : XYChart::rem($data, $ear)->forPaper($ctx->ink())->render() !!}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        {{-- Tables --}}
        @foreach ($module['sections'] as $section)
            @continue($view === 'chart' && ($section['key'] ?? null) === $chartSection)

            @if ($section['type'] === 'grid')
                @php($earList = ($section['ears'] ?? false) ? $ears : [null => null])
                <div class="{{ count($earList) > 1 && count($section['columns']) <= 5 ? 'r-grid-2' : '' }}" style="margin-bottom:1mm">
                    @foreach ($earList as $ear => $earLabel)
                        @php($rows = collect($section['rows'])->map(fn ($label, $rowKey) => [$label, (array) data_get($data, $section['key'].($ear ? '.'.$ear : '').'.'.$rowKey, [])])->filter(fn ($r) => $rowHasData($r[1])))
                        @if ($rows->isNotEmpty())
                            <table class="r-table" style="margin-bottom:0.8mm">
                                <tr>
                                    <th class="r-rowhead {{ $ear ? 'r-'.$ear : '' }}">{{ $ear ? $earLabel : ($section['title'] ?? $section['row_label'] ?? '') }}</th>
                                    @foreach ($section['columns'] as $column)<th>{{ $column['label'] }}{!! ! empty($column['unit']) ? '<br><span class="r-muted" style="font-weight:400">'.e($column['unit']).'</span>' : '' !!}</th>@endforeach
                                </tr>
                                @foreach ($rows as [$label, $row])
                                    <tr>
                                        <td class="r-rowhead {{ ! $ear && isset(Catalog::EARS[array_search($label, $section['rows'], true)]) ? 'r-'.array_search($label, $section['rows'], true) : '' }}">{{ $label }}</td>
                                        @foreach ($section['columns'] as $column)
                                            @php($v = $cellValue($column, $row))
                                            <td class="{{ $resultClass($v) }}">{{ $v }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                    @endforeach
                </div>
            @elseif ($section['type'] === 'list' && ! empty($data[$section['key']]))
                <table class="r-table" style="margin-bottom:1mm">
                    <tr>@foreach ($section['columns'] as $column)<th>{{ $column['label'] }}{{ ! empty($column['unit']) ? ' ('.$column['unit'].')' : '' }}</th>@endforeach</tr>
                    @foreach ($data[$section['key']] as $row)
                        <tr>@foreach ($section['columns'] as $column)<td>{{ $cellValue($column, $row) }}</td>@endforeach</tr>
                    @endforeach
                </table>
            @elseif ($section['type'] === 'images')
                <div class="{{ count($ears) > 1 ? 'r-grid-2' : '' }}" style="margin-bottom:1mm">
                    @foreach ($ears as $ear => $earLabel)
                        <div>
                            <div class="r-{{ $ear }}" style="font-weight:700;margin-bottom:0.5mm">{{ $earLabel }} ear</div>
                            <div class="r-images">
                                @forelse ($data['images'][$ear] ?? [] as $path)
                                    @if ($src = $ctx->asset($path))<img src="{{ $src }}" alt="{{ $earLabel }} ear">@endif
                                @empty
                                    @if (! empty($data['images']))<span class="r-muted">No pictures.</span>@endif
                                @endforelse
                            </div>
                            @if ($key === 'video_otoscopy')
                                @isset($findings[$ear])<div style="margin-top:0.6mm"><span class="r-muted">Findings:</span> {{ $findings[$ear] }}</div>@endisset
                                @if (! empty($data[$ear.'_notes']))<div>{!! nl2br(e($data[$ear.'_notes'])) !!}</div>@endif
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        @endforeach

        {{-- Free-text fields --}}
        @if ($key !== 'video_otoscopy')
            @foreach ($scalars->where('type', 'textarea') as $f)
                @if (! empty($data[$f['key']]))
                    <div style="margin-bottom:0.6mm"><span class="r-muted">{{ $f['label'] }}:</span> {!! nl2br(e($data[$f['key']])) !!}</div>
                @endif
            @endforeach
        @endif
    </div>
@endif
