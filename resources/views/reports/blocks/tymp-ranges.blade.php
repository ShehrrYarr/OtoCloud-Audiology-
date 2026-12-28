@php
    use App\Audiology\TympRanges;
@endphp
{{-- Only with a 226 Hz tympanogram: the ranges are for that probe tone. --}}
@if ($ctx->design || $ctx->tymp('right') || $ctx->tymp('left'))
    <div style="font-size:{{ $o['font_size'] }}pt">
        @if ($o['layout'] === 'compact')
            <table class="r-table">
                <tr><th class="r-rowhead">{{ TympRanges::TITLE }}</th>@foreach (array_keys(TympRanges::ROWS) as $measure)<th>{{ $measure }}</th>@endforeach</tr>
                @foreach (TympRanges::GROUPS as $i => $group)
                    <tr><td class="r-rowhead">{{ $group }}</td>@foreach (TympRanges::ROWS as $values)<td>{{ $values[$i] }}</td>@endforeach</tr>
                @endforeach
            </table>
        @else
            <div class="r-heading" style="text-align:center">{{ TympRanges::TITLE }}</div>
            <table class="r-table">
                <tr><th></th>@foreach (TympRanges::GROUPS as $group)<th>{{ $group }}</th>@endforeach</tr>
                @foreach (TympRanges::ROWS as $measure => $values)
                    <tr><td class="r-rowhead">{{ $measure }}</td>@foreach ($values as $value)<td>{{ $value }}</td>@endforeach</tr>
                @endforeach
            </table>
        @endif
        <div style="text-align:center;margin-top:0.6mm;font-size:0.92em">{{ TympRanges::REFERENCE }}</div>
    </div>
@endif
