<?php

namespace App\Http\Controllers;

use App\Models\HelperConnection;
use App\Models\Lab;
use App\Models\OfflineClinic;
use App\Offline\Baseline;
use App\Offline\ChangeLog;
use App\Offline\Exporter;
use App\Offline\Laptop;
use App\Offline\Merger;
use App\Offline\Package;
use App\Offline\SyncTypes;
use App\Services\AuditLogger;
use App\Services\StorageQuota;
use App\Support\LabFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** The website's side of the sync. Every request comes from a clinic's laptop (app/Offline/SyncRunner). */
class OfflineSyncController extends Controller
{
    private const PAGE = 300;

    private const PAGE_BYTES = 3_000_000;

    /** First contact of a new laptop: the one-time code is exchanged for the laptop's own key. */
    public function setup(Request $request, ChangeLog $log, Baseline $baseline, AuditLogger $audit): JsonResponse
    {
        abort_if(Laptop::is(), 404);
        abort_unless(HelperConnection::isSafe($request), 403, 'This site has no secure (https) connection.');
        $data = $request->validate(['code' => ['required', 'string', 'max:60'], 'name' => ['required', 'string', 'max:80'], 'version' => ['nullable', 'string', 'max:20']]);

        $clinic = OfflineClinic::bySetupCode($data['code']);
        $lab = $clinic?->lab;
        if (! $lab || $lab->is_demo) {
            return response()->json(['message' => 'This setup code is not valid. It works once and for '.OfflineClinic::SETUP_CODE_HOURS.' hours. Make a new one in OtoCloud under Lab settings, Offline.'], 422);
        }
        if ($problem = $lab->accessProblem()) {
            return response()->json(['message' => $problem], 403);
        }
        if (! $clinic->pin_hash) {
            return response()->json(['message' => 'Set the offline PIN first, in OtoCloud under Lab settings, Offline.'], 422);
        }

        set_time_limit(600);
        $replaced = $clinic->token_hash !== null;
        $token = $clinic->connectLaptop($data['name'], $data['version'] ?? null);
        $log->forget(); // changes are noted from here on
        $baseline->build($lab);
        $audit->log('offline.laptop_set_up', $lab, 'Offline laptop '.($replaced ? 'replaced' : 'set up').': '.$data['name'], labId: $lab->id);

        return response()->json([
            'token' => $token,
            'lab' => ['id' => $lab->id, 'slug' => $lab->slug, 'code' => $lab->code, 'name' => $lab->name],
            'timezone' => config('app.timezone'),
            ...$this->hello($clinic->refresh()),
        ]);
    }

    /** Is there internet, and what does the laptop have to know before it syncs? */
    public function status(Request $request): JsonResponse
    {
        return response()->json($this->hello($this->clinic($request)));
    }

    /** Takes the laptop's entries and says for each what became of it. */
    public function push(Request $request, Merger $merger): JsonResponse
    {
        if ($outdated = $this->outdated($request)) {
            return $outdated;
        }
        $request->validate(['since' => ['required', 'integer', 'min:0'], 'records' => ['required', 'array', 'list', 'max:500']]);
        $lab = Lab::findOrFail($this->clinic($request)->lab_id);

        $results = [];
        foreach ($request->input('records') as $record) {
            $results[] = is_array($record)
                ? $merger->apply($lab, $record, (int) $request->input('since'))
                : ['result' => 'refused', 'reason' => 'The entry is damaged.'];
        }

        return response()->json(['results' => $results]);
    }

    /** The clinic's changes after the laptop's last position in the list. */
    public function pull(Request $request, Exporter $exporter): JsonResponse
    {
        if ($outdated = $this->outdated($request)) {
            return $outdated;
        }
        $labId = $this->clinic($request)->lab_id;
        [$no, $id] = array_map('intval', explode(':', (string) $request->query('cursor', '0:0')) + [1 => 0]);

        $after = fn () => DB::table('sync_records')->where('lab_id', $labId)
            ->where(fn ($q) => $q->where('change_no', '>', $no)->orWhere(fn ($q) => $q->where('change_no', $no)->where('id', '>', $id)));
        $now = Laptop::nowMs();
        $left = $after()->count();
        $lines = $after()->orderBy('change_no')->orderBy('id')->limit(self::PAGE)->get();

        // ABR curves are large: stop early enough to keep an answer small.
        $records = [];
        $bytes = 0;
        $taken = 0;
        foreach ($lines->chunk(50) as $chunk) {
            $part = $exporter->export($labId, $chunk->values());
            $bytes += strlen(json_encode($part));
            $records = [...$records, ...$part];
            $taken += $chunk->count();
            $last = $chunk->last();
            if ($bytes > self::PAGE_BYTES) {
                break;
            }
        }

        return response()->json([
            'now' => $now,
            'records' => $records,
            'cursor' => isset($last) ? "{$last->change_no}:{$last->id}" : "{$no}:{$id}",
            'left' => $left - $taken,
        ]);
    }

    /** The laptop got everything. */
    public function done(Request $request): JsonResponse
    {
        $clinic = $this->clinic($request);
        $clinic->update(['last_sync_at' => now(), 'laptop_version' => $request->string('version')->limit(20, '')->toString() ?: $clinic->laptop_version]);

        return response()->json(['ok' => true]);
    }

    /** The laptop has everything sent and removed this clinic, to be set up for another one. */
    public function leave(Request $request, AuditLogger $audit): JsonResponse
    {
        $clinic = $this->clinic($request);
        $audit->log('offline.laptop_left', $clinic->lab, 'Offline laptop taken off this clinic: '.$clinic->laptop_name, labId: $clinic->lab_id);
        $clinic->disconnectLaptop();

        return response()->json(['ok' => true]);
    }

    /** Which of these pictures does the website not have yet? */
    public function missingFiles(Request $request): JsonResponse
    {
        $request->validate(['paths' => ['required', 'array', 'list', 'max:500'], 'paths.*' => ['string', 'max:255']]);
        $labId = $this->clinic($request)->lab_id;

        return response()->json(['missing' => collect($request->input('paths'))
            ->filter(fn ($path) => $this->own($path, $labId) && ! LabFiles::disk()->exists($path))->values()]);
    }

    public function sendFile(Request $request, string $path): Response
    {
        abort_unless($this->own($path, $this->clinic($request)->lab_id) && LabFiles::disk()->exists($path), 404);

        return LabFiles::disk()->response($path);
    }

    public function takeFile(Request $request, StorageQuota $quota): JsonResponse
    {
        $labId = $this->clinic($request)->lab_id;
        $request->validate([
            'path' => ['required', 'string', 'max:255', fn ($a, $v, $fail) => $this->own($v, $labId) ? null : $fail('Unknown place.')],
            'file' => ['required', 'image', 'max:10240'],
        ]);
        $path = $request->input('path');
        if (! LabFiles::disk()->exists($path)) {
            LabFiles::disk()->putFileAs(dirname($path), $request->file('file'), basename($path));
            $quota->forget($labId);
        }

        return response()->json(['ok' => true]);
    }

    /** The newest laptop program. */
    public function package(Request $request): Response
    {
        $package = Package::current();
        abort_unless($package, 404);

        return response()->download($package->path(), 'otocloud-laptop.zip');
    }

    private function hello(OfflineClinic $clinic): array
    {
        $lab = $clinic->lab;
        $package = Package::current();

        return [
            'now' => Laptop::nowMs(),
            'format' => SyncTypes::FORMAT,
            'pin_hash' => $clinic->pin_hash,
            'lab' => [
                'id' => $lab->id, 'slug' => $lab->slug, 'code' => $lab->code, 'name' => $lab->name,
                'is_active' => $lab->is_active, 'subscription_ends_at' => $lab->subscription_ends_at?->toDateString(),
            ],
            'package' => $package ? ['version' => $package->version, 'sha256' => $package->sha256, 'size' => $package->size] : null,
        ];
    }

    /** An old laptop program would drop what it does not understand, so it has to be updated first. */
    private function outdated(Request $request): ?JsonResponse
    {
        return (int) $request->header('X-Sync-Format') === SyncTypes::FORMAT ? null
            : response()->json(['message' => 'OtoCloud on this laptop has to be updated before it can sync.'], 426);
    }

    private function own(mixed $path, int $labId): bool
    {
        return is_string($path) && (LabFiles::parse($path)[0] ?? null) === $labId
            && preg_match('/\.(jpe?g|png|gif|webp|bmp|avif)$/i', $path) === 1;
    }

    private function clinic(Request $request): OfflineClinic
    {
        return $request->attributes->get('offline');
    }
}
