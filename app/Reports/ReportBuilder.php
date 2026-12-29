<?php

namespace App\Reports;

use App\Models\AudiologySession;
use App\Models\Lab;
use App\Reports\Pdf\PdfRenderer;

/** Renders a session with a template to the HTML document or a PDF. */
final class ReportBuilder
{
    public function __construct(
        private BlockRenderer $blocks,
        private PdfRenderer $pdf,
    ) {}

    public function html(AudiologySession $session, array $template, bool $forPdf = false, array $toolbar = [], ?string $paper = null): string
    {
        $context = ReportContext::forSession($session, embedAssets: $forPdf);
        $dynamic = $template['dynamic'] ?? false;
        $paper = $dynamic ? ClinicalReport::paper($paper) : null;
        $layout = $dynamic ? ClinicalReport::layout($context, $paper) : $template['layout'];
        $context->pageCount = count($layout['pages']);

        $pages = [];
        foreach ($layout['pages'] as $i => $page) {
            $context->pageNumber = $i + 1;
            $pages[] = $this->blocks->page($page, $context);
        }

        $patient = $session->patient;

        return view('reports.document', [
            'title' => "{$patient->full_name} — {$template['name']}",
            'subtitle' => "{$patient->full_name} · {$patient->person_id} · ".$session->session_datetime->format('d/m/Y H:i')." · {$template['name']}",
            'layout' => $layout,
            'size' => $layout['size'] ?? 'a4',
            'clinical' => $dynamic,
            'pages' => $pages,
            'forPdf' => $forPdf,
            'templateKey' => $template['key'],
            'templates' => $toolbar['templates'] ?? [],
            'pdfUrl' => $toolbar['pdf_url'] ?? null,
            // Paper choices exist only for the clinical report: value => [label, url].
            'papers' => $dynamic ? ($toolbar['papers'] ?? []) : [],
            'paper' => $paper,
            'flow' => str_contains(implode('', $pages), 'class="r-flow"'),
            'letterhead' => $paper === 'letterhead' ? ClinicalReport::margins($context->lab, $paper) : null,
        ])->render();
    }

    public function pdf(AudiologySession $session, array $template, ?string $paper = null): string
    {
        return $this->pdf->render($this->html($session, $template, forPdf: true, paper: $paper), $template['layout']['orientation'], ($template['dynamic'] ?? false) ? ClinicalReport::size(Lab::findOrFail($session->lab_id)) : 'a4');
    }

    public function filename(AudiologySession $session, array $template): string
    {
        $patient = $session->patient;

        return str("{$patient->person_id} {$patient->last_name} {$session->session_datetime->format('Y-m-d')} {$template['name']}")->slug()->append('.pdf')->toString();
    }
}
