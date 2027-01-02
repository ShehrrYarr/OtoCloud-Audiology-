{{-- A report: print preview in the browser, and the HTML Browsershot turns into a PDF. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @php($frameFonts = $frame ? \App\Reports\Frame\Fonts::used($frame) : [])
    @includeWhen($flow || $clinical || in_array('cambria', $frameFonts, true), 'reports.partials.fonts', ['embed' => $forPdf])
    @include('reports.partials.styles')
    @if ($frame)
        @include('reports.partials.frame-styles')
        <style>{!! \App\Reports\Frame\Fonts::faces($frameFonts, $forPdf) !!}</style>
    @endif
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
        .oto-toolbar .edges { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .oto-toolbar .edges label { opacity: .75; }
        .oto-toolbar .edges input { width: 5.2em; font: inherit; border: 0; border-radius: 6px; padding: 7px 8px; background: #fff; color: #111827; }
        .oto-toolbar button:disabled { opacity: .45; cursor: default; }
        .oto-toolbar :focus-visible, .oto-edge:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
        /* The two lines between which the content is printed. Easy to grab: 16 px high, with a thin line in the middle. */
        .oto-edge { position: absolute; left: 0; right: 0; height: 16px; margin-top: -8px; z-index: 5; cursor: ns-resize; touch-action: none; }
        .oto-edge::before { content: ""; position: absolute; left: 0; right: 0; top: 7px; border-top: 2px dashed #2563eb; }
        .oto-edge span { position: absolute; right: 6px; top: -3px; padding: 2px 9px; border-radius: 11px; background: #2563eb; color: #fff; font: 600 12px/18px system-ui, -apple-system, "Segoe UI", sans-serif; user-select: none; }
        .is-moving .oto-page > .oto-rb { opacity: .35; }
        @media print {
            .oto-edge, .oto-paper-gap { display: none !important; }
            body.is-screen { background: #fff; }
            body.is-screen .oto-page { margin: 0; box-shadow: none; }
            .oto-page + .oto-page { page-break-before: always; }
            .oto-toolbar { display: none !important; }
        }
    </style>
</head>
<body class="oto-report {{ $forPdf ? 'is-pdf' : 'is-screen' }} {{ $clinical ? 'is-clinical' : '' }} {{ $black ? 'is-black' : '' }}">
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
                <select id="paper-switch" data-save="{{ $edgesUrl }}">
                    @foreach ($papers as $value => $p)
                        <option value="{{ $p['url'] }}" data-paper="{{ $value }}" @selected($value === $paper)>{{ $p['label'] }}</option>
                    @endforeach
                </select>
            @endif
            @if ($edges)
                <span class="edges" id="edges" data-edges="{{ json_encode([...$edges, 'paper' => $paper, 'url' => $edgesUrl]) }}">
                    <label for="edge-top">Start</label><input id="edge-top" type="number" step="1" min="{{ $edges['range']['top'][0] }}" max="{{ $edges['range']['top'][1] }}" value="{{ $edges['margins'][0] }}" title="Millimetres from the top of the paper">
                    <label for="edge-bottom">End</label><input id="edge-bottom" type="number" step="1" min="{{ $edges['range']['bottom'][0] }}" max="{{ $edges['range']['bottom'][1] }}" value="{{ $edges['margins'][1] }}" title="Millimetres from the bottom of the paper">
                    <span style="opacity:.75">mm</span>
                    <button type="button" class="ghost" id="edges-save" disabled>Save</button>
                    <button type="button" class="ghost" id="edges-reset" title="Back to {{ $edges['default'][0] }} mm and {{ $edges['default'][1] }} mm">Reset</button>
                </span>
            @endif
            <button type="button" class="primary" onclick="window.print()">Print</button>
            @if ($pdfUrl)
                <a class="ghost" id="pdf-link" href="{{ $pdfUrl }}">Download PDF</a>
            @endif
            <button type="button" class="ghost" onclick="window.close()">Close</button>
            <span class="about">{{ $subtitle }}@if ($edges) · <span id="edges-note" role="status">Drag the blue lines to where the content should start and end.</span>@endif</span>
        </div>
    @endunless

    @foreach ($pages as $html)
        <section class="oto-page {{ $layout['orientation'] === 'landscape' ? 'is-landscape' : '' }} {{ $size === 'letter' ? 'is-letter' : '' }}">{!! $html !!}
            @if ($letterhead && ! $forPdf)
                <div class="oto-paper-gap" style="top:0;height:{{ $letterhead[0] - 2 }}mm">Left blank for your printed header</div>
                <div class="oto-paper-gap" style="bottom:0;height:{{ $letterhead[1] - 2 }}mm">Left blank for your printed footer</div>
            @endif
            @if ($edges && ! $forPdf)
                <div class="oto-edge" data-edge="top" style="top:{{ $edges['margins'][0] }}mm" @if ($loop->first) role="slider" tabindex="0" aria-orientation="vertical" aria-label="Start of the content, mm from the top" aria-valuemin="{{ $edges['range']['top'][0] }}" aria-valuemax="{{ $edges['range']['top'][1] }}" aria-valuenow="{{ $edges['margins'][0] }}" @endif><span>Start {{ $edges['margins'][0] }} mm</span></div>
                <div class="oto-edge" data-edge="bottom" style="top:calc(100% - {{ $edges['margins'][1] }}mm)" @if ($loop->first) role="slider" tabindex="0" aria-orientation="vertical" aria-label="End of the content, mm from the bottom" aria-valuemin="{{ $edges['range']['bottom'][0] }}" aria-valuemax="{{ $edges['range']['bottom'][1] }}" aria-valuenow="{{ $edges['margins'][1] }}" @endif><span>End {{ $edges['margins'][1] }} mm</span></div>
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
                    next.querySelectorAll('[role=slider]').forEach(function (el) { el.removeAttribute('role'); el.removeAttribute('tabindex'); });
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
                    p.querySelectorAll('.r-page').forEach(function (el) { el.textContent = i + 1; });
                    p.querySelectorAll('.r-pages').forEach(function (el) { el.textContent = pages.length; });
                });
            };
            @else
            var paginate = function () {};
            @endif
            var run = function () { try { paginate(); } finally { window.otoReady = true; } };
            document.body.offsetHeight; // lays the page out, which starts loading the fonts it needs
            document.fonts && document.fonts.ready ? document.fonts.ready.then(run) : run();
            window.otoPaginate = run;
        })();
    </script>
    @if (! $forPdf && ! empty($papers) && $edgesUrl)
        <script>
            // The paper the clinic uses is remembered, and so are the lines once they are saved.
            (function () {
                var token = @json(csrf_token());
                var send = function (url, data) {
                    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data) })
                        .then(function (r) { if (!r.ok) throw r; return r.json(); });
                };
                var papers = document.getElementById('paper-switch');
                papers.addEventListener('change', function () {
                    var go = function () { window.location = papers.value; };
                    send(papers.dataset.save, { paper: papers.selectedOptions[0].dataset.paper }).then(go, go);
                });

                var box = document.getElementById('edges');
                if (!box) return;
                var conf = JSON.parse(box.dataset.edges);
                var MM = 96 / 25.4;
                var at = { top: +conf.margins[0], bottom: +conf.margins[1] }, saved = Object.assign({}, at);
                var inputs = { top: document.getElementById('edge-top'), bottom: document.getElementById('edge-bottom') };
                var save = document.getElementById('edges-save'), note = document.getElementById('edges-note');
                var other = { top: 'bottom', bottom: 'top' }, names = { top: 'Start', bottom: 'End' };
                var loading = 0, timer = 0;

                var fit = function (edge, mm) {
                    var range = conf.range[edge];
                    return Math.round(Math.max(range[0], Math.min(range[1], conf.room - at[other[edge]], mm)));
                };
                var show = function () {
                    ['top', 'bottom'].forEach(function (edge) {
                        if (document.activeElement !== inputs[edge]) inputs[edge].value = at[edge];
                        document.querySelectorAll('[data-edge=' + edge + ']').forEach(function (el) {
                            el.style.top = edge === 'top' ? at.top + 'mm' : 'calc(100% - ' + at.bottom + 'mm)';
                            el.firstElementChild.textContent = names[edge] + ' ' + at[edge] + ' mm';
                            if (el.hasAttribute('role')) el.setAttribute('aria-valuenow', at[edge]);
                        });
                    });
                    var same = at.top === saved.top && at.bottom === saved.bottom;
                    save.disabled = same;
                    save.className = same ? 'ghost' : 'primary';
                    if (!same) note.textContent = 'Not saved yet. Press Save to use this for every report on this kind of paper.';
                };
                // The server lays the pages out again for the new space.
                var arrange = function () {
                    var turn = ++loading, url = new URL(window.location.href);
                    url.searchParams.set('paper', conf.paper);
                    url.searchParams.set('top', at.top);
                    url.searchParams.set('bottom', at.bottom);
                    fetch(url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw r; return r.text(); }).then(function (html) {
                        if (turn !== loading) return;
                        var fresh = new DOMParser().parseFromString(html, 'text/html');
                        var pages = fresh.querySelectorAll('.oto-page');
                        if (!pages.length) throw new Error('no pages');
                        var focused = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.edge : null;
                        document.querySelectorAll('.oto-page').forEach(function (el) { el.remove(); });
                        var before = document.querySelector('.oto-toolbar');
                        Array.from(pages).reverse().forEach(function (el) { before.after(document.adoptNode(el)); });
                        document.getElementById('pdf-link').href = fresh.getElementById('pdf-link').href;
                        window.otoPaginate();
                        document.body.classList.remove('is-moving');
                        show();
                        if (focused) document.querySelector('[role=slider][data-edge=' + focused + ']').focus({ preventScroll: true });
                    }).catch(function () {
                        if (turn !== loading) return;
                        document.body.classList.remove('is-moving');
                        note.textContent = 'The pages could not be arranged again. Please reload this page.';
                    });
                };
                var move = function (edge, mm, wait) {
                    var next = fit(edge, mm);
                    if (next === at[edge]) return;
                    at[edge] = next;
                    show();
                    clearTimeout(timer);
                    if (wait !== null) timer = setTimeout(arrange, wait);
                };

                document.addEventListener('pointerdown', function (event) {
                    var line = event.target.closest && event.target.closest('.oto-edge');
                    if (!line || event.button) return;
                    event.preventDefault();
                    var edge = line.dataset.edge, page = line.closest('.oto-page'), start = at[edge];
                    // Where the line was grabbed, so it does not jump to the pointer.
                    var grab = event.clientY - (line.getBoundingClientRect().top + 8);
                    document.body.classList.add('is-moving');
                    var follow = function (e) {
                        var paper = page.getBoundingClientRect(), y = e.clientY - grab;
                        move(edge, (edge === 'top' ? y - paper.top : paper.bottom - y) / MM, null);
                    };
                    var drop = function () {
                        document.removeEventListener('pointermove', follow);
                        document.removeEventListener('pointerup', drop);
                        document.removeEventListener('pointercancel', drop);
                        if (at[edge] === start) document.body.classList.remove('is-moving'); else arrange();
                    };
                    document.addEventListener('pointermove', follow);
                    document.addEventListener('pointerup', drop);
                    document.addEventListener('pointercancel', drop);
                });
                document.addEventListener('keydown', function (event) {
                    var line = event.target.closest && event.target.closest('.oto-edge');
                    var step = { ArrowUp: -1, ArrowDown: 1, PageUp: -10, PageDown: 10 }[event.key];
                    if (!line || !step) return;
                    event.preventDefault();
                    move(line.dataset.edge, at[line.dataset.edge] + (line.dataset.edge === 'top' ? step : -step), 400);
                });
                ['top', 'bottom'].forEach(function (edge) {
                    inputs[edge].addEventListener('input', function () { if (inputs[edge].value !== '' && +inputs[edge].value >= conf.range[edge][0]) move(edge, +inputs[edge].value, 500); });
                    inputs[edge].addEventListener('change', function () { inputs[edge].value = at[edge]; });
                });
                document.getElementById('edges-reset').addEventListener('click', function () {
                    at = { top: conf.default[0], bottom: conf.default[1] };
                    show();
                    arrange();
                });
                save.addEventListener('click', function () {
                    save.disabled = true;
                    send(conf.url, { paper: conf.paper, top: at.top, bottom: at.bottom }).then(function () {
                        saved = Object.assign({}, at);
                        show();
                        note.textContent = 'Saved for this kind of paper.';
                    }).catch(function (r) {
                        save.disabled = false;
                        note.textContent = r.status === 423 ? 'This laptop had no internet for 30 days, so this cannot be saved. You can still print it like this.' : 'Not saved. Please try again.';
                    });
                });
            })();
        </script>
    @endif
</body>
</html>
