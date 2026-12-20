<?php

namespace App\Reports;

use App\Models\AudiologySession;
use App\Reports\Pdf\PdfRenderer;

/** Renders a session with a template to the A4 HTML document or a PDF. */
final class ReportBuilder
{
    public function __construct(
        private BlockRenderer $blocks,
        private PdfRenderer $pdf,
    ) {}

    public function html(AudiologySession $session, array $template, bool $forPdf = false, array $toolbar = []): string
    {
        $context = ReportContext::forSession($session, embedAssets: $forPdf);
        $layout = $template['layout'];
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
            'pages' => $pages,
            'forPdf' => $forPdf,
            'templateKey' => $template['key'],
            'templates' => $toolbar['templates'] ?? [],
            'pdfUrl' => $toolbar['pdf_url'] ?? null,
        ])->render();
    }

    public function pdf(AudiologySession $session, array $template): string
    {
        return $this->pdf->render($this->html($session, $template, forPdf: true), $template['layout']['orientation']);
    }

    public function filename(AudiologySession $session, array $template): string
    {
        $patient = $session->patient;

        return str("{$patient->person_id} {$patient->last_name} {$session->session_datetime->format('Y-m-d')} {$template['name']}")->slug()->append('.pdf')->toString();
    }
}
