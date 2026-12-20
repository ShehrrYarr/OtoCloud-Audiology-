<?php

namespace App\Reports;

use App\Models\Lab;
use App\Models\ReportTemplate;
use Illuminate\Support\Collection;

/**
 * Built-in and lab templates behind one key space: built-ins by name
 * ("audiogram"), lab templates by id ("12").
 */
final class TemplateRepository
{
    public const DEFAULT = 'audiogram';

    /** @return Collection<int, array{key: string, name: string, description: ?string, layout: array, builtin: bool, favourite: bool, default: bool}> */
    public function forLab(Lab $lab): Collection
    {
        $favourites = (array) $lab->setting('reports.favourites', []);
        $default = $this->defaultKey($lab);

        $builtIn = collect(BuiltInTemplates::all())->map(fn ($t, $key) => [
            'key' => $key, 'name' => $t['name'], 'description' => $t['description'], 'layout' => $t['layout'],
            'builtin' => true, 'favourite' => in_array($key, $favourites, true), 'default' => $key === $default,
        ])->values();

        $own = ReportTemplate::query()->where('lab_id', $lab->id)->orderBy('name')->get()->map(fn (ReportTemplate $t) => [
            'key' => (string) $t->id, 'name' => $t->name, 'description' => $t->description, 'layout' => $t->layout_json,
            'builtin' => false, 'favourite' => $t->is_favourite, 'default' => (string) $t->id === $default,
        ]);

        return $builtIn->concat($own)->values();
    }

    public function find(Lab $lab, ?string $key): ?array
    {
        return $key === null ? null : $this->forLab($lab)->firstWhere('key', $key);
    }

    public function findOrDefault(Lab $lab, ?string $key): array
    {
        return $this->find($lab, $key) ?? $this->find($lab, $this->defaultKey($lab)) ?? $this->find($lab, self::DEFAULT);
    }

    public function defaultKey(Lab $lab): string
    {
        $key = (string) $lab->setting('reports.default_template', self::DEFAULT);

        return isset(BuiltInTemplates::all()[$key]) || ReportTemplate::where('lab_id', $lab->id)->whereKey($key)->exists() ? $key : self::DEFAULT;
    }

    public function setDefault(Lab $lab, string $key): void
    {
        abort_unless($this->find($lab, $key), 404);
        $this->writeSetting($lab, 'reports.default_template', $key);
    }

    public function toggleFavourite(Lab $lab, string $key): void
    {
        if (isset(BuiltInTemplates::all()[$key])) {
            $favourites = (array) $lab->setting('reports.favourites', []);
            $favourites = in_array($key, $favourites, true) ? array_values(array_diff($favourites, [$key])) : [...$favourites, $key];
            $this->writeSetting($lab, 'reports.favourites', $favourites);

            return;
        }

        $template = ReportTemplate::where('lab_id', $lab->id)->findOrFail($key);
        $template->update(['is_favourite' => ! $template->is_favourite]);
    }

    private function writeSetting(Lab $lab, string $key, mixed $value): void
    {
        $settings = $lab->settings_json ?? [];
        data_set($settings, $key, $value);
        $lab->update(['settings_json' => $settings]);
    }
}
