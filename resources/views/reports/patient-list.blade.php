<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Patient list · {{ $lab->name }}</title>
    <style>
        @page { size: letter; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0 auto; max-width: 216mm; padding: 6mm; font: 10pt/1.35 Cambria, Georgia, serif; color: #000; background: #fff; }
        h1 { font-size: 15pt; margin: 0; }
        h2 { font-size: 11pt; margin: 6mm 0 2mm; }
        .head { display: flex; justify-content: space-between; gap: 8mm; align-items: baseline; border-bottom: 1px solid #000; padding-bottom: 2mm; }
        .filters { margin: 2mm 0 4mm; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #777; padding: 1mm 1.6mm; text-align: left; vertical-align: top; }
        th { font-weight: 700; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        .totals { display: flex; gap: 8mm; align-items: flex-start; break-inside: avoid; }
        .totals table { width: auto; min-width: 60mm; }
        .print { font: 600 10pt system-ui, sans-serif; padding: 2mm 5mm; margin-bottom: 5mm; cursor: pointer; }
        @media print { body { padding: 0; } .print { display: none; } }
    </style>
</head>
<body>
    <button type="button" class="print" onclick="window.print()">Print</button>
    <div class="head"><h1>{{ $lab->name }}</h1><div>Patient list</div></div>
    <p class="filters">{{ $visits->summary() }}<br><strong>{{ $rows->count() }} {{ Str::plural('patient', $rows->count()) }}</strong>, {{ $rows->where('new', true)->count() }} new. Printed on {{ \App\Support\ClinicClock::now()->format('d/m/Y') }}.</p>

    <table>
        <thead><tr><th>No.</th><th>Person ID</th><th>Name</th><th>Mobile</th><th>Referring doctor</th><th>Tests</th><th>Last visit</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td class="nowrap">{{ $row['patient']->person_id }}</td>
                    <td>{{ $row['patient']->full_name }}{{ $row['new'] ? ' (new)' : '' }}</td>
                    <td class="nowrap">{{ $row['patient']->mobile_display }}</td>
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
</body>
</html>
