{{-- The patient list on paper. The browser splits it into pages, each with the clinic's header and footer. --}}
@php
    use App\Reports\ClinicalReport;
    use App\Reports\Frame\Fonts;
    use App\Reports\Frame\Renderer;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Patient list · {{ $lab->name }}</title>
    @include('reports.partials.fonts', ['embed' => false])
    @include('reports.partials.frame-styles')
    <style>
        {!! $frame ? Fonts::faces(Fonts::used($frame)) : '' !!}
        @page { size: {{ $size === 'letter' ? 'letter' : 'A4' }}; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 10pt/1.35 Cambria, Caladea, Georgia, serif; color: #000; background: #e5e7eb; }
        .sheet { position: relative; width: {{ $paper_size[0] }}mm; height: {{ $paper_size[1] }}mm; margin: 8mm auto; overflow: hidden; background: #fff; box-shadow: 0 2px 14px rgba(0, 0, 0, 0.18); }
        .content { position: absolute; left: 12mm; right: 12mm; top: {{ $margins[0] }}mm; height: {{ $paper_size[1] - $margins[0] - $margins[1] }}mm; }
        h1 { font-size: 15pt; margin: 0; }
        h2 { font-size: 11pt; margin: 0 0 2mm; }
        .head { display: flex; justify-content: space-between; gap: 8mm; align-items: baseline; border-bottom: 1px solid #000; padding-bottom: 2mm; }
        .filters { margin: 2mm 0 4mm; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #777; padding: 1mm 1.6mm; text-align: left; vertical-align: top; }
        .list { table-layout: fixed; }
        .list td { overflow-wrap: anywhere; }
        th { font-weight: 700; }
        .num { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        .totals { display: flex; gap: 8mm; align-items: flex-start; padding-top: 6mm; }
        .totals table { width: auto; min-width: 60mm; }
        .bar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 10px 18px; background: #111827; color: #fff; font: 14px/1.2 system-ui, sans-serif; }
        .bar button, .bar select { font: inherit; border: 0; border-radius: 6px; padding: 7px 14px; cursor: pointer; }
        .bar button { background: #2563eb; color: #fff; }
        .grow { flex: 1; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { margin: 0; box-shadow: none; break-after: page; }
            .sheet:last-of-type { break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <strong>Patient list</strong><span class="grow"></span>
        <label for="paper">Paper</label>
        <select id="paper" onchange="window.location = this.value">
            @foreach (ClinicalReport::PAPERS as $value => $label)
                <option value="{{ request()->fullUrlWithQuery(['paper' => $value]) }}" @selected($value === $paper)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="button" onclick="window.print()">Print</button>
    </div>

    <section class="sheet">
        {!! $frame ? Renderer::page($frame, $context, $paper_size[0]) : '' !!}
        <div class="content">
            <div class="head"><h1>{{ $frame ? 'Patient list' : $lab->name }}</h1>@unless ($frame)<div>Patient list</div>@endunless</div>
            <p class="filters">{{ $visits->summary() }}<br><strong>{{ $rows->count() }} {{ Str::plural('patient', $rows->count()) }}</strong>, {{ $rows->where('new', true)->count() }} new. Printed on {{ \App\Support\ClinicClock::now()->format('d/m/Y') }}.</p>
            <table class="list">
                <colgroup><col style="width:6%"><col style="width:13%"><col style="width:19%"><col style="width:15%"><col style="width:17%"><col style="width:18%"><col style="width:12%"></colgroup>
                <thead><tr><th>No.</th><th>Person ID</th><th>Name</th><th>Mobile</th><th>Referring doctor</th><th>Tests</th><th>Last visit</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td>{{ $row['patient']->person_id }}</td>
                            <td>{{ $row['patient']->full_name }}{{ $row['new'] ? ' (new)' : '' }}</td>
                            <td>{{ $row['patient']->mobile_display }}</td>
                            <td>{{ $row['patient']->referringDoctor?->name }}</td>
                            <td>{{ $row['tests'] }}</td>
                            <td class="nowrap">{{ $row['last'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No patients match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($rows->isNotEmpty())
                <div class="totals">
                    <div>
                        <h2>Patients per doctor</h2>
                        <table>@foreach ($doctors as $doctor)<tr><td>{{ $doctor->name }}</td><td class="num">{{ $doctor->total }}</td></tr>@endforeach</table>
                    </div>
                    @if ($tests)
                        <div>
                            <h2>Tests done</h2>
                            <table>@foreach ($tests as $key => $total)<tr><td>{{ \App\Support\PatientVisits::tests()[$key] }}</td><td class="num">{{ $total }}</td></tr>@endforeach</table>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <script>
        // Rows that don't fit go to a next sheet, under the same column names.
        (function () {
            var split = function () {
                var sheet = document.querySelector('.sheet'), content = sheet.querySelector('.content');
                var empty = sheet.cloneNode(true);
                empty.querySelector('.content').innerHTML = '';
                var table = content.querySelector('.list'), totals = content.querySelector('.totals');
                var bare = table.cloneNode(true);
                bare.tBodies[0].innerHTML = '';
                var bottom = function () { return content.getBoundingClientRect().bottom + 0.5; };
                var next = function () {
                    var fresh = empty.cloneNode(true);
                    sheet.after(fresh);
                    sheet = fresh;
                    content = fresh.querySelector('.content');
                };
                for (;;) {
                    var rows = Array.from(table.tBodies[0].rows), limit = bottom();
                    var at = rows.findIndex(function (row) { return row.getBoundingClientRect().bottom > limit; });
                    if (at < 0) break;
                    var rest = rows.slice(Math.max(1, at));
                    if (!rest.length) break;
                    if (totals) totals.remove();
                    next();
                    table = content.appendChild(bare.cloneNode(true));
                    rest.forEach(function (row) { table.tBodies[0].append(row); });
                    if (totals) content.append(totals);
                }
                if (totals && totals.getBoundingClientRect().bottom > bottom() && content.children.length > 1) {
                    totals.remove();
                    next();
                    content.append(totals);
                }
                // A long list of doctors continues on further sheets too.
                while (totals && totals.getBoundingClientRect().bottom > bottom()) {
                    var end = bottom(), long = Array.from(totals.querySelectorAll('tr')).filter(function (row) { return row.getBoundingClientRect().bottom > end; });
                    if (!long.length || long.length === totals.querySelectorAll('tr').length) break;
                    var more = totals.cloneNode(true), tables = totals.querySelectorAll('table'), others = more.querySelectorAll('table');
                    others.forEach(function (t) { t.innerHTML = ''; });
                    tables.forEach(function (t, i) { long.filter(function (row) { return t.contains(row); }).forEach(function (row) { others[i].append(row); }); });
                    others.forEach(function (t) { if (!t.rows.length) t.parentNode.remove(); });
                    next();
                    content.append(more);
                    totals = more;
                }
                var sheets = document.querySelectorAll('.sheet');
                sheets.forEach(function (s, i) {
                    s.querySelectorAll('.r-page').forEach(function (el) { el.textContent = i + 1; });
                    s.querySelectorAll('.r-pages').forEach(function (el) { el.textContent = sheets.length; });
                });
            };
            document.body.offsetHeight;
            document.fonts && document.fonts.ready ? document.fonts.ready.then(split) : split();
        })();
    </script>
</body>
</html>
