<?php

use App\Portal\PortalAccess;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('My reports')] class extends Component {
    #[Computed]
    public function sessions()
    {
        return PortalAccess::sessions()->withCount('audiogramPoints', 'tympanometryRecords', 'modules', 'deviceTests')->get();
    }
}; ?>

<div>
    <x-page-header title="My reports" subtitle="Printable reports of your signed-off hearing tests." />

    <div class="card mb-0">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-body-tertiary">
                    <tr><th scope="col">Date</th><th scope="col">Test</th><th scope="col">Includes</th><th scope="col" class="text-end">Report</th></tr>
                </thead>
                <tbody>
                    @forelse ($this->sessions as $s)
                        <tr wire:key="rep-{{ $s->id }}">
                            <td class="fw-medium text-nowrap">{{ $s->session_datetime->format('d M Y') }}</td>
                            <td>{{ $s->protocol_name }}<div class="fs-12 text-muted">{{ $s->examiner_name ? 'Examiner '.$s->examiner_name : '' }}</div></td>
                            <td>
                                @if ($s->audiogram_points_count)<span class="badge bg-danger-subtle text-danger">Audiogram</span>@endif
                                @if ($s->tympanometry_records_count)<span class="badge bg-info-subtle text-info">Tympanogram</span>@endif
                                @if ($s->device_tests_count)<span class="badge bg-primary-subtle text-primary">ABR / OAE</span>@endif
                                @if ($s->modules_count)<span class="badge bg-secondary-subtle text-secondary">+{{ $s->modules_count }} tests</span>@endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('portal.results', $s) }}" wire:navigate class="btn btn-sm btn-light">View</a>
                                <a href="{{ route('portal.reports.preview', $s) }}" target="_blank" class="btn btn-sm btn-light"><i class="ri-printer-line me-1"></i>Print</a>
                                <a data-download href="{{ route('portal.reports.pdf', $s) }}" class="btn btn-sm btn-primary"><i class="ri-download-2-line me-1"></i>PDF</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">No reports yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
