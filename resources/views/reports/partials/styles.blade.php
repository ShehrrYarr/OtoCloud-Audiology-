{{-- Report CSS: shared by print preview, PDF (inlined) and the designer canvas. Everything is scoped to .oto-report. --}}
<style>
    .oto-report { --r-text: #1f2937; --r-muted: #6b7280; --r-line: #d1d5db; --r-right: #e0262f; --r-left: #1f4fd8; color: var(--r-text); font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; font-size: 9pt; line-height: 1.3; }
    .oto-report *, .oto-report *::before, .oto-report *::after { box-sizing: border-box; }
    .oto-report .oto-page { position: relative; width: 210mm; height: 297mm; background: #fff; overflow: hidden; }
    .oto-report .oto-page.is-landscape { width: 297mm; height: 210mm; }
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
    .oto-report .r-plain { display: flex; flex-wrap: wrap; gap: 1mm 6mm; }
    .oto-report .r-kv-label { color: var(--r-muted); font-size: 0.85em; }
    .oto-report .r-kv-value { font-weight: 600; }
    .oto-report .r-badges { display: flex; flex-wrap: wrap; gap: 1mm 4mm; margin-top: 0.8mm; }
    .oto-report .r-pass { color: #15803d; font-weight: 600; }
    .oto-report .r-refer { color: #b91c1c; font-weight: 600; }
    .oto-report .r-images { display: flex; gap: 3mm; flex-wrap: wrap; }
    .oto-report .r-images img { width: 30mm; height: 30mm; object-fit: cover; border-radius: 50%; background: #000; }
    .oto-report .r-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 3mm; }
    .oto-report .r-patient, .oto-report .r-flow { font-family: Cambria, "Noto Serif", Georgia, "Times New Roman", serif; }
    .oto-report .r-patient { width: 100%; border-collapse: collapse; font-weight: 700; line-height: 1.2; }
    .oto-report .r-patient td { padding: 0.9mm 1mm; }
    .oto-report .r-patient tr:first-child td { border-bottom: 0.3mm solid #4b5563; }
    .oto-report .r-patient .r-patient-right { width: 38%; border-left: 0.3mm solid #4b5563; padding-left: 4mm; }
    .oto-report .r-patient .r-patient-ref { font-size: 0.86em; font-weight: 400; }
    .oto-report .r-flow { height: 100%; overflow: hidden; line-height: 1.38; }
    .oto-report .r-flow p { margin: 0 0 0.8mm; overflow-wrap: anywhere; }
    .oto-report .r-flow .r-para { margin-bottom: 3mm; text-align: justify; }
    .oto-report .r-flow .r-h { font-weight: 700; text-decoration: underline; text-underline-offset: 0.6mm; margin: 3mm 0 0.8mm; }
    .oto-report .r-flow > .r-h:first-child { margin-top: 0; }
    .oto-report .r-flow .r-bullet { padding-left: 9mm; position: relative; }
    .oto-report .r-flow .r-bullet::before { content: "\2022"; position: absolute; left: 4.5mm; }
    .oto-report .r-fork { display: flex; flex-wrap: wrap; gap: 1mm 12mm; }
    .oto-report .r-legend td, .oto-report .r-legend th { padding: 0.2mm 1mm; text-align: center; }
    .oto-report .r-legend svg { width: 4.5mm; height: 4.5mm; display: inline-block; vertical-align: middle; }
</style>
