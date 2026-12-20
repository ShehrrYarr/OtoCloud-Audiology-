{{-- A4 report: print preview in the browser, and the HTML Browsershot turns into a PDF. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @include('reports.partials.styles')
    <style>
        @page { size: A4 {{ $layout['orientation'] }}; margin: 0; }
        html, body { margin: 0; padding: 0; }
        body.is-screen { background: #e5e7eb; }
        body.is-screen .oto-page { margin: 12mm auto; box-shadow: 0 2px 14px rgba(0, 0, 0, 0.18); }
        body.is-pdf .oto-page + .oto-page, body.is-print .oto-page + .oto-page { page-break-before: always; }
        .oto-toolbar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 10px; padding: 10px 18px; background: #111827; color: #fff; font: 14px/1.2 system-ui, -apple-system, "Segoe UI", sans-serif; }
        .oto-toolbar .grow { flex: 1; }
        .oto-toolbar a, .oto-toolbar button, .oto-toolbar select { font: inherit; border: 0; border-radius: 6px; padding: 7px 14px; cursor: pointer; text-decoration: none; }
        .oto-toolbar .primary { background: #2563eb; color: #fff; }
        .oto-toolbar .ghost { background: #374151; color: #fff; }
        .oto-toolbar select { background: #fff; color: #111827; }
        @media print {
            body.is-screen { background: #fff; }
            body.is-screen .oto-page { margin: 0; box-shadow: none; }
            .oto-page + .oto-page { page-break-before: always; }
            .oto-toolbar { display: none !important; }
        }
    </style>
</head>
<body class="oto-report {{ $forPdf ? 'is-pdf' : 'is-screen' }}">
    @unless ($forPdf)
        <div class="oto-toolbar">
            <strong>Print preview</strong>
            <span style="opacity:.75">{{ $subtitle }}</span>
            <span class="grow"></span>
            @if (! empty($templates))
                <label for="template-switch" style="opacity:.75">Template</label>
                <select id="template-switch" onchange="window.location = this.value">
                    @foreach ($templates as $t)
                        <option value="{{ $t['url'] }}" @selected($t['key'] === $templateKey)>{{ $t['name'] }}</option>
                    @endforeach
                </select>
            @endif
            <button type="button" class="primary" onclick="window.print()">Print</button>
            @if ($pdfUrl)
                <a class="ghost" href="{{ $pdfUrl }}">Download PDF</a>
            @endif
            <button type="button" class="ghost" onclick="window.close()">Close</button>
        </div>
    @endunless

    @foreach ($pages as $html)
        <section class="oto-page {{ $layout['orientation'] === 'landscape' ? 'is-landscape' : '' }}">{!! $html !!}</section>
    @endforeach
</body>
</html>
