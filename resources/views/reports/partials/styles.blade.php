{{-- Report CSS: shared by print preview, PDF (inlined) and the designer canvas. Everything is scoped to .oto-report. --}}
<style>
    .oto-report { --r-text: #1f2937; --r-muted: #6b7280; --r-line: #d1d5db; --r-right: #e0262f; --r-left: #1f4fd8; color: var(--r-text); font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; font-size: 9pt; line-height: 1.3; }
    .oto-report *, .oto-report *::before, .oto-report *::after { box-sizing: border-box; }
    .oto-report .oto-page { position: relative; width: 210mm; height: 297mm; background: #fff; overflow: hidden; }
    .oto-report .oto-page.is-landscape { width: 297mm; height: 210mm; }
    .oto-report .oto-page.is-letter { width: 215.9mm; height: 279.4mm; }
    .oto-report .oto-rb { position: absolute; overflow: hidden; }
    .oto-report .oto-rb.has-border { border: 0.25mm solid var(--r-line); border-radius: 1.5mm; }
    .oto-report .oto-rb.has-border > * { padding: 1mm 1.5mm; }
    .oto-report .r-fill { width: 100%; height: 100%; }
    .oto-report .r-col { display: flex; flex-direction: column; width: 100%; height: 100%; }
    .oto-report .r-col > * { flex-shrink: 0; }
    .oto-report .r-col > .r-grow { flex: 1 1 0; }
    .oto-report .r-grid-fill { grid-template-rows: minmax(0, 1fr); }
    .oto-report .r-grow { flex: 1 1 auto; min-height: 0; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .oto-report .r-grow > svg, .oto-report .r-chart svg { width: 100%; height: 100%; display: block; }
    .oto-report .r-heading { font-weight: 700; margin: 0 0 0.8mm; font-size: 1.05em; }
    .oto-report .r-muted { color: var(--r-muted); }
    .oto-report .r-right { color: var(--r-right); }
    .oto-report .r-left { color: var(--r-left); }
    .oto-report .r-center { text-align: center; }
    .oto-report .r-chart-title { text-align: center; font-weight: 700; font-size: 11pt; margin-bottom: 0.5mm; }
    .oto-report .r-placeholder { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; text-align: center; color: #9ca3af; border: 0.3mm dashed #cbd5e1; border-radius: 1mm; font-size: 8pt; padding: 1mm; }
    .oto-report table.r-table { width: 100%; border-collapse: collapse; }
    .oto-report table.r-table th, .oto-report table.r-table td { border: 0.2mm solid var(--r-line); padding: 0.5mm 1mm; text-align: center; vertical-align: middle; }
    .oto-report table.r-table th { background: #f3f4f6; font-weight: 600; }
    .oto-report table.r-table th.r-rowhead, .oto-report table.r-table td.r-rowhead { text-align: left; white-space: nowrap; }
    .oto-report .r-card { border: 0.3mm solid #9ca3af; border-radius: 3mm; padding: 1.5mm 3mm; display: flex; flex-wrap: wrap; gap: 1mm 8mm; height: 100%; align-content: center; }
    .oto-report .r-card .r-kv { display: flex; flex-direction: column; min-width: 25mm; }
    /* The clinic's own report: a centred box with the client's details under each other. */
    .oto-report .r-client-box { border: 0.3mm solid #333; border-radius: 2.5mm; padding: 1mm 5mm; height: 100%; display: grid; align-content: space-evenly; color: #000; }
    .oto-report .r-client-box.is-low { grid-template-columns: auto auto; column-gap: 8mm; }
    .oto-report .r-client-box .r-kv-label { color: #000; font-size: 1em; font-weight: 700; margin-right: 2.5mm; }
    .oto-report .r-client-box .r-kv-value { font-weight: 400; overflow-wrap: anywhere; }
    .oto-report .r-frame { border: 0.3mm solid #333; padding: 1.2mm 1.5mm 1.5mm; }
    .oto-report .r-values { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.3mm 2mm; padding: 0.5mm 0 0; font-size: 9pt; line-height: 1.25; text-align: center; }
    .oto-report .r-values .r-last { grid-column: 1 / -1; }
    .oto-report .r-plain { display: flex; flex-wrap: wrap; gap: 1mm 6mm; }
    .oto-report .r-kv-label { color: var(--r-muted); font-size: 0.85em; }
    .oto-report .r-kv-value { font-weight: 600; }
    .oto-report .r-badges { display: flex; flex-wrap: wrap; gap: 1mm 4mm; margin-top: 0.8mm; }
    .oto-report .r-pass { color: #15803d; font-weight: 600; }
    .oto-report .r-refer { color: #b91c1c; font-weight: 600; }
    .oto-report .r-images { display: flex; gap: 3mm; flex-wrap: wrap; }
    .oto-report .r-images img { width: 30mm; height: 30mm; object-fit: cover; border-radius: 50%; background: #000; }
    .oto-report .r-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 3mm; }
    /* Page 1 follows the clinic's Word page. Sizes are in em so that shrinking the text shrinks the gaps too: 3em = Word's 12.7 mm tab at 12 pt. */
    .oto-report .r-patient, .oto-report .r-flow { font-family: Cambria, Caladea, Georgia, "Times New Roman", serif; font-kerning: none; font-variant-ligatures: none; /* as in Word */ }
    .oto-report.is-clinical, .oto-report.is-clinical svg, .oto-report.is-clinical svg text { font-family: Cambria, Caladea, Georgia, "Times New Roman", serif; }
    .oto-report.is-clinical .r-patient, .oto-report.is-clinical .r-flow { color: #000; }
    .oto-report .r-patient { width: 100%; border-collapse: collapse; font-weight: 700; line-height: 1.172; }
    .oto-report .r-patient td { height: 5.66mm; padding: 0 1.9mm 0 0.3mm; vertical-align: top; }
    .oto-report .r-patient tr:first-child td { border-bottom: 0.26mm solid #808080; }
    .oto-report .r-patient .r-patient-right { width: 33.2%; border-left: 0.26mm solid #808080; text-align: right; }
    /* Laid out four times larger and scaled down: Windows rounds Cambria's letter widths at text sizes, which would break lines at other words than Word and the PDF. */
    .oto-report .r-flow { width: 400%; height: 400%; transform: scale(0.25); transform-origin: 0 0; font-size: calc(var(--r-size, 12) * 4pt); overflow: hidden; line-height: 1.172; }
    .oto-report .r-flow p { margin: 0; overflow-wrap: anywhere; }
    .oto-report .r-flow .r-para { margin-bottom: 1.17em; text-align: justify; }
    .oto-report .r-flow .r-h { font-weight: 700; text-decoration: underline; margin: 1.2em 0 0; }
    .oto-report .r-flow .r-h-tuning_fork { font-size: 0.917em; margin-top: 0.2em; }
    .oto-report .r-flow .r-h-aud { margin-top: 1.37em; }
    .oto-report .r-flow .r-h-plan { margin-top: 2.05em; }
    .oto-report .r-flow > .r-h:first-child { margin-top: 0; }
    .oto-report .r-flow .r-line { padding-left: 3em; text-indent: -3em; }
    .oto-report .r-flow .r-line > b { display: inline-block; min-width: 3em; padding-right: 0.3em; text-indent: 0; }
    .oto-report .r-flow .r-more { text-indent: 0; }
    .oto-report .r-flow .r-bullet { padding-left: 3em; position: relative; }
    .oto-report .r-flow .r-bullet::before { content: "\2022"; position: absolute; left: 1.5em; font-family: Arial, sans-serif; }
    .oto-report .r-flow .r-note { text-align: center; font-style: italic; margin-top: 0.35em; }
    .oto-report .r-flow .r-big { font-size: 1.1em; }
    .oto-report .r-otoscopy { display: grid; grid-template-columns: 47.9fr 15.9fr 44.4fr 12.7fr 44.2fr; align-items: baseline; min-height: 1.25em; overflow-wrap: anywhere; }
    .oto-report .r-otoscopy > * { font-size: 0.833em; }
    .oto-report .r-flow .r-otoscopy > .r-h { margin: 0; font-size: 0.917em; white-space: nowrap; }
    .oto-report .r-otoscopy > span:not(.r-h) { padding-right: 1em; }
    .oto-report .r-fork { display: grid; grid-template-columns: 78.4fr 86.7fr; font-size: 0.917em; }
    .oto-report .r-fork u { font-weight: 700; text-decoration: underline dotted; }
    .oto-report .r-fork-row { padding-left: 4.25em; }
    .oto-report .r-fork-row > u { display: inline-block; min-width: 4.02em; }
    .oto-report .r-test-box { border: 0.25mm solid var(--r-line); padding: 0.8mm 1mm; text-align: center; line-height: 1.25; }
    .oto-report .r-facts { width: 100%; border-collapse: collapse; margin-top: 0.8mm; }
    .oto-report .r-facts td { padding: 0.2mm 1mm; width: 50%; }
    .oto-report .r-abr-tables .r-table th, .oto-report .r-abr-tables .r-table td { padding: 0.2mm 0.4mm; line-height: 1.15; white-space: nowrap; }
    .oto-report .r-abr-tables .r-table td { height: var(--r-cell); }
    .oto-report .r-abr-tables .r-two { font-size: 0.86em; line-height: 1.05; }
    /* Black and white printer: nothing coloured or light grey, which would come out as dots. */
    .oto-report.is-black, .oto-report .is-black { --r-text: #000; --r-muted: #000; --r-line: #555; --r-right: #000; --r-left: #000; }
    .oto-report.is-black table.r-table th { background: #fff; font-weight: 700; }
    .oto-report.is-black .r-pass, .oto-report.is-black .r-refer { color: #000; }
    .oto-report.is-black .oto-rb-title > * { color: #000 !important; }
    /* As small as on the clinic's own report: the symbols stand side by side. */
    .oto-report .r-legend { border: 0.25mm solid #333; border-collapse: separate; border-spacing: 0; padding: 0.5mm 1.2mm; line-height: 1.1; }
    .oto-report .r-legend td, .oto-report .r-legend th { padding: 0; text-align: center; white-space: nowrap; }
    .oto-report .r-legend th { font-size: 0.9em; }
    .oto-report .r-legend .r-legend-row { padding-right: 1.5mm; text-align: left; }
    .oto-report .r-legend svg { width: 4.4mm; height: 4.4mm; margin: 0 0.1mm; display: block; overflow: visible; }
    .oto-report .r-legend .r-ff { padding-right: 1mm; } /* room for the small F */
</style>
