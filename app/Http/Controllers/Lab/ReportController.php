<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Models\AudiologySession;
use App\Models\Lab;
use App\Reports\ClinicalReport;
use App\Reports\ReportBuilder;
use App\Reports\TemplateRepository;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Throwable;

/** Print preview (HTML) and PDF download of a session report. */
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

        $paper = ClinicalReport::paper($request->query('paper'), $lab);
        $margins = $this->margins($request, $lab, $paper);
        // The paper choice is only part of the address for the report that has one.
        $query = fn (array $t, string $paper) => ['template' => $t['key'], ...($t['dynamic'] ? ['paper' => $paper] : [])];

        $toolbar = [
            'templates' => $this->templates->forLab($lab)->map(fn ($t) => [
                'key' => $t['key'], 'name' => $t['name'], 'url' => route('lab.reports.preview', [$session, ...$query($t, $paper)]),
            ])->all(),
            'papers' => collect(ClinicalReport::PAPERS)->map(fn ($label, $value) => [
                'label' => $label, 'url' => route('lab.reports.preview', [$session, ...$query($template, $value)]),
            ])->all(),
            'pdf_url' => route('lab.reports.pdf', [$session, ...$query($template, $paper), ...($margins && $template['dynamic'] ? ['top' => $margins[0], 'bottom' => $margins[1]] : [])]),
            'edges_url' => route('lab.reports.paper'),
        ];

        return response($this->builder->html($session, $template, toolbar: $toolbar, paper: $paper, margins: $margins));
    }

    /** Remembers the paper this clinic uses and, when they were moved, where the content starts and ends on it. */
    public function paper(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'paper' => ['required', Rule::in(array_keys(ClinicalReport::PAPERS))],
            'top' => ['nullable', 'required_with:bottom', 'numeric'],
            'bottom' => ['nullable', 'required_with:top', 'numeric'],
        ]);
        $lab = $request->user()->lab;
        $settings = $lab->settings_json ?? [];
        data_set($settings, 'reports.paper', $data['paper']);
        $margins = null;

        if (isset($data['top']) && ClinicalReport::hasMovableMargins($data['paper'])) {
            $margins = ClinicalReport::fitMargins($lab, (float) $data['top'], (float) $data['bottom']);
            data_set($settings, "reports.{$data['paper']}_top", $margins[0]);
            data_set($settings, "reports.{$data['paper']}_bottom", $margins[1]);
        }
        $lab->update(['settings_json' => $settings]);
        if ($margins) {
            $audit->log('lab.report_margins', $lab, "Report start and end changed ({$data['paper']} paper): {$margins[0]} mm and {$margins[1]} mm");
        }

        return response()->json(['margins' => $margins]);
    }

    /** @return array{0: float, 1: float}|null margins from the address: moved in the preview but not saved */
    private function margins(Request $request, Lab $lab, string $paper): ?array
    {
        if (! is_numeric($request->query('top')) || ! is_numeric($request->query('bottom')) || ! ClinicalReport::hasMovableMargins($paper)) {
            return null;
        }

        return ClinicalReport::fitMargins($lab, (float) $request->query('top'), (float) $request->query('bottom'));
    }

    public function pdf(Request $request, AudiologySession $session, AuditLogger $audit): Response
    {
        Gate::authorize('view', $session->patient);
        $lab = $request->user()->lab;
        $template = $this->templates->findOrDefault($lab, $request->query('template'));

        $paper = ClinicalReport::paper($request->query('paper'), $lab);

        try {
            $pdf = $this->builder->pdf($session, $template, $paper, $this->margins($request, $lab, $paper));
        } catch (Throwable $e) {
            report($e);

            $previewUrl = route('lab.reports.preview', [$session, 'template' => $template['key'], ...($template['dynamic'] ? ['paper' => $paper] : [])]);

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
