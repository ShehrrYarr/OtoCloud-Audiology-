<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Reports\ClinicalReport;
use App\Reports\Frame\Frame;
use App\Reports\Layout;
use App\Reports\ReportContext;
use App\Services\AuditLogger;
use App\Support\ClinicClock;
use App\Support\PatientVisits;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/** The filtered patient list on paper and as an Excel file. */
class PatientListController extends Controller
{
    public function print(Request $request): View
    {
        $visits = $this->visits($request);
        $lab = $request->user()->lab;
        $paper = ClinicalReport::paper(is_string($request->query('paper')) ? $request->query('paper') : null, $lab);

        return view('reports.patient-list', [
            'lab' => $lab,
            // The same paper as for reports: with the clinic's header and footer, or room for printed paper.
            'paper' => $paper,
            'size' => ClinicalReport::size($lab),
            'paper_size' => Layout::size('portrait', ClinicalReport::size($lab)),
            'margins' => ClinicalReport::margins($lab, $paper),
            'frame' => $paper === 'full' ? Frame::forLab($lab) : null,
            'context' => ReportContext::blank($lab),
            'visits' => $visits,
            'rows' => $this->rows($visits),
            'doctors' => $visits->doctorTotals(),
            'tests' => $visits->testTotals(),
        ]);
    }

    public function excel(Request $request, AuditLogger $audit): Response
    {
        $visits = $this->visits($request);
        $rows = $this->rows($visits);
        $audit->log('lab.patient_list_downloaded', $request->user()->lab, "Patient list downloaded: {$rows->count()} patients ({$visits->summary()})");

        $content = Xlsx::make(
            'Patients',
            ['Person ID', 'First name', 'Last name', 'Mobile', 'Referring doctor', 'Tests', 'Visits', 'Last visit', 'New'],
            $rows->map(fn ($row) => [
                $row['patient']->person_id, $row['patient']->first_name, $row['patient']->last_name, $row['patient']->mobile_display,
                $row['patient']->referringDoctor?->name, $row['tests'], (int) $row['patient']->visits, $row['last'], $row['new'] ? 'New' : null,
            ]),
            [14, 18, 18, 16, 28, 40, 8, 12, 8],
        );

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="patients-'.ClinicClock::today().'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function visits(Request $request): PatientVisits
    {
        $text = fn (string $key) => is_string($value = $request->query($key)) ? $value : null;

        return new PatientVisits($text('doctor') ?? '', (array) $request->query('tests', []), $text('from'), $text('to'));
    }

    private function rows(PatientVisits $visits): Collection
    {
        $patients = $visits->patients()->get();
        $tests = $visits->testsDone($patients);

        return $patients->toBase()->map(fn ($patient) => [
            'patient' => $patient,
            'tests' => implode(', ', $tests[$patient->id] ?? []),
            'last' => CarbonImmutable::parse($patient->last_visit)->format('d/m/Y'),
            'new' => $visits->isNew($patient),
        ]);
    }
}
