<?php

namespace App\Reports;

use App\Charts\Ink;
use App\DeviceTests\DeviceResults;
use App\Models\AudiologySession;
use App\Models\Lab;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Everything a report needs, loaded once: lab letterhead, client, session and
 * all of its results. Blocks only read from here.
 */
final class ReportContext
{
    public int $pageNumber = 1;

    public int $pageCount = 1;

    /** Rendering inside the designer: empty blocks show a placeholder instead of disappearing. */
    public bool $design = false;

    /**
     * @param  array<string, array>  $modules  module_key => payload
     */
    public function __construct(
        public readonly Lab $lab,
        public readonly ?Patient $patient,
        public readonly ?AudiologySession $session,
        public readonly Collection $points,
        public readonly Collection $tymps,
        public readonly Collection $reflexes,
        public readonly array $modules,
        public readonly bool $embedAssets = false,
        public readonly DeviceResults $device = new DeviceResults(new Collection),
    ) {}

    public static function forSession(AudiologySession $session, bool $embedAssets = false): self
    {
        $session->loadMissing(['patient.referringDoctor', 'audiogramPoints', 'tympanometryRecords', 'acousticReflexes', 'modules']);
        $lab = Lab::findOrFail($session->lab_id);

        return new self(
            lab: $lab,
            patient: $session->patient,
            session: $session,
            points: $session->audiogramPoints,
            tymps: $session->tympanometryRecords,
            reflexes: $session->acousticReflexes,
            modules: $session->modules->mapWithKeys(fn ($m) => [$m->module_key => $m->payload_json ?? []])->all(),
            embedAssets: $embedAssets,
            device: DeviceResults::forSession($session, $lab),
        );
    }

    /** No session chosen (designer without data): blocks show their placeholders. */
    public static function blank(Lab $lab): self
    {
        return new self($lab, null, null, collect(), collect(), collect(), []);
    }

    public function module(string $key): array
    {
        return $this->modules[$key] ?? [];
    }

    public function tymp(string $ear, int $probe = 226)
    {
        return $this->tymps->first(fn ($t) => $t->ear === $ear && (int) $t->probe_hz === $probe);
    }

    /** URL for the browser, or a data: URI when the HTML is rendered to PDF. */
    public function asset(?string $path): ?string
    {
        if (! $path || ! \App\Support\LabFiles::disk()->exists($path)) {
            return null;
        }

        if (! $this->embedAssets) {
            return \App\Support\LabFiles::url($path);
        }

        $mime = \App\Support\LabFiles::disk()->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(\App\Support\LabFiles::disk()->get($path));
    }

    /** Colour or solid black, as the clinic's printer needs. */
    public function ink(): Ink
    {
        return Ink::forLab($this->lab);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->lab->setting($key, $default);
    }
}
