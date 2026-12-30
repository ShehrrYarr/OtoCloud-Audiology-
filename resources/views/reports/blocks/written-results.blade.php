@php
    $sections = (new \App\Reports\WrittenReport($ctx))->sections();
    $rows = fn (string $text) => array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn ($t) => $t !== ''));
    $doctor = $ctx->patient?->referringDoctor?->name;
    // The referring doctor's name is bold in the plan.
    $plan = fn (string $row) => $doctor ? str_replace(e($doctor), '<b>'.e($doctor).'</b>', e($row)) : e($row);
@endphp
{{-- Every direct child is a unit the page-break script in document.blade.php may move to a continuation page. --}}
@if (! $ctx->session)
    <div class="r-placeholder">Written results — history, tests done, the result of each test and the management plan</div>
@else
<div class="r-flow" style="--r-size:{{ $o['font_size'] }}">
    @foreach ($sections as $section)
        @php
            $lines = array_values(array_filter($section['lines'], fn ($l) => trim($l['text']) !== ''));
        @endphp
        @continue($lines === [] && ! isset($section['fork']))

        {{-- Otoscopy fits on one line; long findings are printed like the other sections. --}}
        @if (in_array($section['key'], ['otoscopy', 'apr'], true) && collect($lines)->every(fn ($l) => mb_strlen($l['text']) <= 120))
            <div class="r-otoscopy">
                <span class="r-h">{{ $section['title'] }}:</span>
                @foreach ($lines as $line)<b>{{ $line['label'] }} :</b><span>{!! implode('<br>', array_map('e', $rows($line['text']))) !!}</span>@endforeach
            </div>
            @continue
        @endif

        @if ($section['title'] !== '')
            <div class="r-h r-h-{{ $section['key'] }}">{{ $section['title'] }}:</div>
        @endif

        @isset($section['fork'])
            @php
                $tests = $section['fork']['ears'];
                if ($section['fork']['weber']) {
                    // Weber has one result for both ears and is printed beside Rinne.
                    $tests = array_merge(array_slice($tests, 0, isset($tests['Rinne']) ? 1 : 0), ['Weber' => ['' => $section['fork']['weber']]], array_slice($tests, isset($tests['Rinne']) ? 1 : 0));
                }
            @endphp
            <div class="r-fork">
                @foreach ($tests as $test => $ears)
                    <div><u>{{ $test }}:</u>@foreach ($ears as $ear => $value)<div class="r-fork-row">@if ($ear !== '')<u>{{ $ear }}: </u>@endif{{ $value }}</div>@endforeach</div>
                @endforeach
            </div>
        @endisset

        @foreach ($lines as $line)
            @foreach ($rows($line['text']) as $i => $row)
                @if ($section['bullets'] ?? false)
                    <p class="r-bullet">{!! $plan(preg_replace('/^[•*-]\s+/u', '', $row)) !!}</p>
                @elseif ($line['note'])
                    <p class="r-note">{{ $row }}</p>
                @else
                    <p @class(['r-big' => $section['key'] === 'oae', 'r-line' => $line['label'] !== '', 'r-more' => $line['label'] !== '' && $i > 0, 'r-para' => $section['title'] === ''])>@if ($line['label'] !== '' && $i === 0)<b>{{ $line['label'] }}: </b>@endif{{ $row }}</p>
                @endif
            @endforeach
        @endforeach
    @endforeach
</div>
@endif
