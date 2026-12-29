{{-- A report: print preview in the browser, and the HTML Browsershot turns into a PDF. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @includeWhen($flow || $clinical, 'reports.partials.fonts', ['embed' => $forPdf])
    @include('reports.partials.styles')
    <style>
        @page { size: {{ $size === 'letter' ? 'letter' : 'A4' }} {{ $layout['orientation'] }}; margin: 0; }
        html, body { margin: 0; padding: 0; }
        body.is-screen { background: #e5e7eb; }
        body.is-screen .oto-page { margin: 12mm auto; box-shadow: 0 2px 14px rgba(0, 0, 0, 0.18); }
        body.is-pdf .oto-page + .oto-page, body.is-print .oto-page + .oto-page { page-break-before: always; }
        .oto-toolbar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; padding: 10px 18px; background: #111827; color: #fff; font: 14px/1.2 system-ui, -apple-system, "Segoe UI", sans-serif; }
        .oto-toolbar .grow { flex: 1; }
        .oto-toolbar .about { flex: 1 1 100%; opacity: .75; font-size: 13px; }
        .oto-toolbar select { max-width: 100%; }
        .oto-toolbar a, .oto-toolbar button { white-space: nowrap; }
        .oto-toolbar a, .oto-toolbar button, .oto-toolbar select { font: inherit; border: 0; border-radius: 6px; padding: 7px 14px; cursor: pointer; text-decoration: none; }
        .oto-toolbar .primary { background: #2563eb; color: #fff; }
        .oto-toolbar .ghost { background: #374151; color: #fff; }
        .oto-toolbar select { background: #fff; color: #111827; }
        .oto-paper-gap { position: absolute; left: 0; right: 0; display: flex; align-items: center; justify-content: center; color: #64748b; font: 12px/1.3 system-ui, -apple-system, "Segoe UI", sans-serif; background: repeating-linear-gradient(45deg, #f8fafc 0 8px, #eef2f7 8px 16px); }
        @media print {
            .oto-paper-gap { display: none !important; }
            body.is-screen { background: #fff; }
            body.is-screen .oto-page { margin: 0; box-shadow: none; }
            .oto-page + .oto-page { page-break-before: always; }
            .oto-toolbar { display: none !important; }
        }
    </style>
</head>
<body class="oto-report {{ $forPdf ? 'is-pdf' : 'is-screen' }} {{ $clinical ? 'is-clinical' : '' }}">
    @unless ($forPdf)
        <div class="oto-toolbar">
            <strong>Print preview</strong>
            <span class="grow"></span>
            @if (! empty($templates))
                <label for="template-switch" style="opacity:.75">Template</label>
                <select id="template-switch" onchange="window.location = this.value">
                    @foreach ($templates as $t)
                        <option value="{{ $t['url'] }}" @selected($t['key'] === $templateKey)>{{ $t['name'] }}</option>
                    @endforeach
                </select>
            @endif
            @if (! empty($papers))
                <label for="paper-switch" style="opacity:.75">Paper</label>
                <select id="paper-switch" onchange="window.location = this.value">
                    @foreach ($papers as $value => $p)
                        <option value="{{ $p['url'] }}" @selected($value === $paper)>{{ $p['label'] }}</option>
                    @endforeach
                </select>
            @endif
            <button type="button" class="primary" onclick="window.print()">Print</button>
            @if ($pdfUrl)
                <a class="ghost" href="{{ $pdfUrl }}">Download PDF</a>
            @endif
            <button type="button" class="ghost" onclick="window.close()">Close</button>
            <span class="about">{{ $subtitle }}</span>
        </div>
    @endunless

    @foreach ($pages as $html)
        <section class="oto-page {{ $layout['orientation'] === 'landscape' ? 'is-landscape' : '' }} {{ $size === 'letter' ? 'is-letter' : '' }}">{!! $html !!}
            @if ($letterhead && ! $forPdf)
                <div class="oto-paper-gap" style="top:0;height:{{ $letterhead[0] - 2 }}mm">Left blank for your printed header</div>
                <div class="oto-paper-gap" style="bottom:0;height:{{ $letterhead[1] - 2 }}mm">Left blank for your printed footer</div>
            @endif
        </section>
    @endforeach

    <script>
        // Measured only once the fonts are in; the PDF maker waits for otoReady.
        (function () {
            @if ($flow)
            var tooTall = function (box) { return box.scrollHeight > box.clientHeight + 4; };
            // Written results that don't fit continue on a copy of their page, so nothing is cut off.
            var paginate = function () {
                var flow = document.querySelector('.r-flow');
                var page = flow && flow.closest('.oto-page');
                @if ($clinical)
                // First the text shrinks a little, never below 10 pt.
                for (var size = 12; flow && tooTall(flow) && size > 10;) flow.style.setProperty('--r-size', size -= 0.5);
                @endif
                for (var guard = 0; flow && tooTall(flow) && guard < 12; guard++) {
                    var next = page.cloneNode(true);
                    var rest = next.querySelector('.r-flow');
                    rest.innerHTML = '';
                    while (tooTall(flow) && flow.children.length > 1) rest.prepend(flow.lastElementChild);
                    // A heading stays with its first line.
                    while (flow.children.length > 1 && flow.lastElementChild.classList.contains('r-h')) rest.prepend(flow.lastElementChild);
                    // A short section moves as a whole: its lines are not printed on different pages.
                    var units = Array.from(flow.children), start = units.length - 1;
                    var isPart = function (el) { return el && !/r-h|r-para|r-bullet|r-otoscopy/.test(el.className); };
                    if (isPart(rest.firstElementChild)) {
                        while (start > 0 && units.length - start < 4 && isPart(units[start])) start--;
                        if (start > 0 && units[start].classList.contains('r-h')) units.slice(start).reverse().forEach(function (el) { rest.prepend(el); });
                    }
                    if (tooTall(flow)) {
                        // One paragraph taller than the page: split it between words.
                        var whole = flow.lastElementChild, words = whole.textContent.split(' '), low = 1, high = words.length;
                        var tail = whole.cloneNode(false);
                        while (low < high) {
                            var mid = Math.ceil((low + high) / 2);
                            whole.textContent = words.slice(0, mid).join(' ');
                            if (tooTall(flow)) high = mid - 1; else low = mid;
                        }
                        whole.textContent = words.slice(0, low).join(' ');
                        tail.textContent = words.slice(low).join(' ');
                        if (tail.textContent) rest.prepend(tail);
                    }
                    if (!rest.children.length) break;
                    page.after(next);
                    page = next;
                    flow = rest;
                }
                var pages = document.querySelectorAll('.oto-page');
                pages.forEach(function (p, i) {
                    p.querySelectorAll('.oto-rb-page_number > *').forEach(function (el) { el.textContent = 'Page ' + (i + 1) + ' of ' + pages.length; });
                });
            };
            @else
            var paginate = function () {};
            @endif
            var run = function () { try { paginate(); } finally { window.otoReady = true; } };
            document.body.offsetHeight; // lays the page out, which starts loading the fonts it needs
            document.fonts && document.fonts.ready ? document.fonts.ready.then(run) : run();
        })();
    </script>
</body>
</html>
