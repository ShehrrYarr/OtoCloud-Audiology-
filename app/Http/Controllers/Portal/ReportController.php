<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AudiologySession;
use App\Portal\PortalAccess;
use App\Reports\ClinicalReport;
use App\Reports\ReportBuilder;
use App\Reports\TemplateRepository;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** A customer's own reports: the clinical report, with the lab's header and footer (they have no letterhead paper). */
class ReportController extends Controller
{
    public function __construct(
        private ReportBuilder $builder,
        private TemplateRepository $templates,
    ) {}

    public function preview(Request $request, AudiologySession $session): Response
    {
        $session = $this->authorizeSession($session);
        $template = $this->templates->find($request->user()->lab, ClinicalReport::KEY);

        return response($this->builder->html($session, $template, toolbar: [
            'templates' => [],
            'pdf_url' => route('portal.reports.pdf', $session),
        ], paper: 'full'));
    }

    public function pdf(Request $request, AudiologySession $session, AuditLogger $audit): Response
    {
        $session = $this->authorizeSession($session);
        $template = $this->templates->find($request->user()->lab, ClinicalReport::KEY);

        try {
            $pdf = $this->builder->pdf($session, $template, 'full');
        } catch (Throwable $e) {
            report($e);

            $previewUrl = route('portal.reports.preview', $session);

            // downloads.js reads the header and opens the print preview instead of retrying.
            return response()->view('reports.pdf-unavailable', ['previewUrl' => $previewUrl], 503, ['X-Report-Preview' => $previewUrl]);
        }

        $audit->log('portal.report_pdf', $session, 'Patient downloaded their report');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->builder->filename($session, $template).'"',
        ]);
    }

    private function authorizeSession(AudiologySession $session): AudiologySession
    {
        // 404 rather than 403: a patient shouldn't learn that other sessions exist.
        $session = PortalAccess::session($session);
        Gate::authorize('view', $session->patient);

        return $session;
    }
}
