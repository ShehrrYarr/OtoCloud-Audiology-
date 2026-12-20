<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Sidebar menu per role. Items whose route is not registered yet are skipped,
 * so the menu grows as modules are built.
 */
final class Navigation
{
    /**
     * @return list<array{title: string, items: list<array{label: string, icon: string, route: string}>}>
     */
    public static function for(User $user): array
    {
        $sections = match ($user->role) {
            Role::SuperAdmin => [
                ['title' => 'Platform', 'items' => [
                    ['label' => 'Dashboard', 'icon' => 'ri-dashboard-3-line', 'route' => 'ops.dashboard'],
                    ['label' => 'Labs', 'icon' => 'ri-building-2-line', 'route' => 'ops.labs'],
                    ['label' => 'Plans & limits', 'icon' => 'ri-price-tag-3-line', 'route' => 'ops.plans'],
                    ['label' => 'Audit log', 'icon' => 'ri-file-list-3-line', 'route' => 'ops.audit'],
                ]],
            ],
            Role::LabAdmin => [
                ['title' => 'Workspace', 'items' => [
                    ['label' => 'Dashboard', 'icon' => 'ri-dashboard-3-line', 'route' => 'lab.dashboard'],
                    ['label' => 'Clients & Journal', 'icon' => 'ri-contacts-book-2-line', 'route' => 'lab.clients'],
                    ['label' => 'Appointments', 'icon' => 'ri-calendar-schedule-line', 'route' => 'lab.appointments'],
                ]],
                ['title' => 'Diagnostic Suite', 'items' => [
                    ['label' => 'Audiometry (AUD)', 'icon' => 'ri-line-chart-line', 'route' => 'lab.audiometry'],
                    ['label' => 'Tympanometry (IMP)', 'icon' => 'ri-pulse-line', 'route' => 'lab.tympanometry'],
                    ['label' => 'Extended tests', 'icon' => 'ri-stethoscope-line', 'route' => 'lab.modules'],
                ]],
                ['title' => 'Reports', 'items' => [
                    ['label' => 'Print wizard', 'icon' => 'ri-printer-line', 'route' => 'lab.reports'],
                    ['label' => 'Report designer', 'icon' => 'ri-layout-masonry-line', 'route' => 'lab.report-designer'],
                ]],
                ['title' => 'Lab', 'items' => [
                    ['label' => 'Lab settings', 'icon' => 'ri-settings-3-line', 'route' => 'lab.settings'],
                ]],
            ],
            Role::Customer => [
                ['title' => 'My hearing', 'items' => [
                    ['label' => 'Dashboard', 'icon' => 'ri-dashboard-3-line', 'route' => 'portal.dashboard'],
                    ['label' => 'Results', 'icon' => 'ri-line-chart-line', 'route' => 'portal.results'],
                    ['label' => 'Appointments', 'icon' => 'ri-calendar-schedule-line', 'route' => 'portal.appointments'],
                    ['label' => 'Reports', 'icon' => 'ri-file-pdf-2-line', 'route' => 'portal.reports'],
                ]],
            ],
        };

        return collect($sections)
            ->map(fn (array $section) => [
                ...$section,
                'items' => array_values(array_filter($section['items'], fn (array $item) => Route::has($item['route']))),
            ])
            ->filter(fn (array $section) => $section['items'] !== [])
            ->values()
            ->all();
    }
}
