<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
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
                    ['label' => 'Device tests', 'icon' => 'ri-usb-line', 'route' => 'lab.device-tests'],
                ]],
                ['title' => 'Reports', 'items' => [
                    ['label' => 'Print wizard', 'icon' => 'ri-printer-line', 'route' => 'lab.reports'],
                    ['label' => 'Report designer', 'icon' => 'ri-layout-masonry-line', 'route' => 'lab.report-designer'],
                    ['label' => 'Patient list', 'icon' => 'ri-group-line', 'route' => 'lab.patient-list'],
                ]],
                ['title' => 'Lab', 'items' => [
                    ['label' => 'Lab settings', 'icon' => 'ri-settings-3-line', 'route' => 'lab.settings'],
                    ['label' => 'Referring doctors', 'icon' => 'ri-stethoscope-line', 'route' => 'lab.doctors'],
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

    /**
     * Lab admin top bar: main pages as direct links, Reports as a dropdown and
     * Lab settings as a gear icon. Labels/icons come from the sidebar menu.
     *
     * @return array{links: list<array>, groups: list<array>, settings: ?array}
     */
    public static function topBar(User $user, ?Request $request = null): array
    {
        $request ??= request();
        $items = collect(self::for($user))->flatMap(fn (array $section) => $section['items'])->keyBy('route');
        $mark = fn (array $item) => [...$item, 'active' => self::isActive($item['route'], $request)];
        // Shorter labels so the row fits a 1200px screen; the full label is kept as a tooltip.
        $short = ['lab.clients' => 'Clients', 'lab.audiometry' => 'Audiometry', 'lab.tympanometry' => 'Tympanometry'];

        $links = collect(['lab.dashboard', 'lab.clients', 'lab.appointments', 'lab.audiometry', 'lab.tympanometry', 'lab.modules'])
            ->filter(fn ($route) => $items->has($route))
            ->map(fn ($route) => [...$mark($items[$route]), 'short' => $short[$route] ?? $items[$route]['label']])
            ->values()->all();

        $reports = collect(['lab.reports', 'lab.report-designer', 'lab.patient-list'])
            ->filter(fn ($route) => $items->has($route))
            ->map(fn ($route) => $mark($items[$route]))
            ->values()->all();

        return [
            'links' => $links,
            'groups' => $reports === [] ? [] : [[
                'label' => 'Reports', 'icon' => 'ri-file-chart-line', 'items' => $reports,
                'active' => collect($reports)->contains('active', true),
            ]],
            // The gear covers every Lab settings section (Clinic & reports, Header & footer, Referring doctors, History checks, Sentiero, Offline).
            'settings' => $items->has('lab.settings')
                ? [...$items['lab.settings'], 'active' => $request->routeIs('lab.settings', 'lab.header-footer', 'lab.doctors', 'lab.history-checks', 'lab.helper', 'lab.offline')]
                : null,
        ];
    }

    /**
     * Which menu entry a page belongs to. The Diagnostic Suite lives under
     * /lab/clients/{patient}/suite/{test}, so it is matched by its test tab.
     */
    public static function isActive(string $route, Request $request): bool
    {
        if ($request->routeIs('lab.suite')) {
            $test = (string) $request->route('test');

            return match ($route) {
                'lab.audiometry' => $test === 'aud',
                'lab.tympanometry' => $test === 'imp',
                'lab.modules' => ! in_array($test, ['aud', 'imp'], true),
                default => false,
            };
        }

        return $request->routeIs($route);
    }
}
