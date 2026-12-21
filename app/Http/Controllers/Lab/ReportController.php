<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Models\AudiologySession;
use App\Reports\ReportBuilder;
use App\Reports\TemplateRepository;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** Print preview (A4 HTML) and PDF download of a session report. */
class ReportController extends Controller
{
    public function __construct(
        private ReportBuilder $builder,
        private TemplateRepository $templates,
    ) {}

    public function preview(Request $request, AudiologySession $session): Response
    {
        Gate::authorize('view', $session->patient);
        $lab = $request->user()->lab;
        $template = $this->templates->findOrDefault($lab, $request->query('template'));

        $toolbar = [
            'templates' => $this->templates->forLab($lab)->map(fn ($t) => [
                'key' => $t['key'], 'name' => $t['name'], 'url' => route('lab.reports.preview', [$session, 'template' => $t['key']]),
            ])->all(),
            'pdf_url' => route('lab.reports.pdf', [$session, 'template' => $template['key']]),
        ];

        return response($this->builder->html($session, $template, toolbar: $toolbar));
    }

    public function pdf(Request $request, AudiologySession $session, AuditLogger $audit): Response
    {
        Gate::authorize('view', $session->patient);
        $template = $this->templates->findOrDefault($request->user()->lab, $request->query('template'));

        try {
            $pdf = $this->builder->pdf($session, $template);
        } catch (Throwable $e) {
            report($e);

            $previewUrl = route('lab.reports.preview', [$session, 'template' => $template['key']]);

            // downloads.js reads the header and opens the print preview instead of retrying.
            return response()->view('reports.pdf-unavailable', ['previewUrl' => $previewUrl], 503, ['X-Report-Preview' => $previewUrl]);
        }

        $audit->log('report.pdf', $session, "PDF report ({$template['name']}) for {$session->patient->full_name}");

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->builder->filename($session, $template).'"',
        ]);
    }
}
