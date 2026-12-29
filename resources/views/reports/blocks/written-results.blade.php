@php
    $sections = (new \App\Reports\WrittenReport($ctx))->sections();
    $rows = fn (string $text) => array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn ($t) => $t !== ''));
@endphp
{{-- Every direct child is a unit the page-break script in document.blade.php may move to a continuation page. --}}
@if (! $ctx->session)
    <div class="r-placeholder">Written results — history, tests done, the result of each test and the management plan</div>
@else
<div class="r-flow" style="font-size:{{ $o['font_size'] }}pt">
    @foreach ($sections as $section)
        @php($lines = array_values(array_filter(\App\Reports\WrittenReport::printedLines($section), fn ($l) => trim($l['text']) !== '')))
        @continue($lines === [] && ! isset($section['fork']))

        @if ($section['title'] !== '')
            <div class="r-h">{{ $section['title'] }}:</div>
        @endif

        @isset($section['fork'])
            @php($fork = $section['fork'])
            <div class="r-fork">
                @foreach ($fork['ears'] as $test => $ears)
                    <div><strong>{{ $test }}:</strong>@foreach ($ears as $ear => $value)<div><b>{{ $ear }}:</b> {{ $value }}</div>@endforeach</div>
                @endforeach
                @if ($fork['weber'])<div><strong>Weber:</strong><div>{{ $fork['weber'] }}</div></div>@endif
                @if ($fork['frequency'])<div class="r-muted">{{ $fork['frequency'] }} fork</div>@endif
            </div>
        @endisset

        @foreach ($lines as $line)
            @foreach ($rows($line['text']) as $i => $row)
                @if ($section['bullets'] ?? false)
                    <p class="r-bullet">{{ preg_replace('/^[•*-]\s+/u', '', $row) }}</p>
                @else
                    <p @class(['r-line' => $line['label'] !== '', 'r-para' => $section['title'] === ''])>@if ($line['label'] !== '' && $i === 0)<b>{{ $line['label'] }}:</b> @endif{{ $row }}</p>
                @endif
            @endforeach
        @endforeach
    @endforeach
</div>
@endif
