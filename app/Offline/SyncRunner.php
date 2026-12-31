<?php

namespace App\Offline;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\OfflineClinic;
use App\Models\User;
use App\Support\LabFiles;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** The laptop's side of the sync: sends what was entered here, then fetches what is new on the website. */
class SyncRunner
{
    private const BATCH = 200;

    private const BATCH_BYTES = 2_000_000;

    public function __construct(private ChangeLog $log, private Exporter $exporter, private Merger $merger, private TenantContext $tenant) {}

    /** Connects this laptop to its clinic. $code is the setup code from Lab settings, Offline. */
    public function setUp(string $code, string $computer): void
    {
        [$address, $secret] = explode('#', trim($code), 2) + [1 => ''];
        $url = parse_url($address);
        $loopback = in_array($url['host'] ?? '', ['127.0.0.1', 'localhost'], true);
        if (! str_starts_with($secret, 'set_') || ! isset($url['host']) || (($url['scheme'] ?? '') !== 'https' && ! $loopback)) {
            throw new SyncProblem('This is not a complete setup code. Copy it again from OtoCloud: Lab settings, Offline.');
        }

        $answer = $this->read($this->attempt(fn () => Http::acceptJson()->connectTimeout(10)->timeout(600)
            ->post(rtrim($address, '/').'/setup', ['code' => $secret, 'name' => $computer, 'version' => config('otocloud.offline.version')])));

        DB::transaction(function () use ($answer, $address) {
            // The same number as on the website, because file names contain it.
            $lab = Lab::find($answer['lab']['id']) ?? (new Lab)->forceFill(['id' => $answer['lab']['id']]);
            $this->log->quietly(fn () => $lab->forceFill(collect($answer['lab'])->only('slug', 'code', 'name')->all())->saveQuietly());
            Laptop::put(['address' => rtrim($address, '/'), 'token' => Crypt::encryptString($answer['token']), 'cursor' => '0:0', 'since' => 0, 'ready' => false, 'left' => null, 'clinic_removed' => false]);
            $this->learn($answer);
        });
    }

    /**
     * One full round. Throws SyncProblem if it could not finish; what was exchanged until then stays.
     *
     * @return array{sent: int, received: int}
     */
    public function run(): array
    {
        $lab = Laptop::lab() ?? throw new SyncProblem('This laptop is not set up yet.');

        return $this->tenant->run($lab->id, function () use ($lab) {
            $hello = $this->read($this->attempt(fn () => $this->http(8)->get($this->url('status'))));
            $this->learn($hello);
            if ($hello['format'] !== SyncTypes::FORMAT) {
                throw new SyncProblem('OtoCloud on this laptop is being updated. It syncs again after that.', 'update');
            }

            // Until every picture is through as well, also when this round is cut off in the middle.
            if (Laptop::waiting()) {
                Laptop::put(['files_open' => true]);
            }
            $sent = $this->push($lab);
            $received = $this->pull($lab);
            if ($sent || $received || ! Laptop::isReady() || Laptop::get('files_open')) {
                $this->files($lab);
            }
            $this->read($this->attempt(fn () => $this->http()->post($this->url('done'), ['version' => config('otocloud.offline.version')])));
            Laptop::put(['ready' => true, 'left' => 0, 'error' => null]);

            return ['sent' => $sent, 'received' => $received];
        });
    }

    private function push(Lab $lab): int
    {
        $sent = 0;
        $this->correctTimes($lab->id);
        // Entries that depend on a deleted client need a second and third turn.
        for ($round = 0; $round < 200; $round++) {
            $lines = $this->waiting($lab->id);
            if ($lines->isEmpty()) {
                break;
            }
            $records = $this->exporter->export($lab->id, $lines);
            [$records, $lines] = $this->fit($records, $lines);
            // Rows that went away together with their client: nothing to send.
            $gone = $lines->reject(fn ($line) => collect($records)->contains('no', (int) $line->change_no));
            DB::table('sync_records')->whereIn('id', $gone->pluck('id'))->update(['pending' => false]);
            if (! $records) {
                continue;
            }

            $answer = $this->read($this->attempt(fn () => $this->http(120)->post($this->url('push'), [
                'since' => (int) Laptop::get('since', 0),
                'records' => array_map(fn ($r) => collect($r)->except('no')->all(), $records),
            ])));

            foreach ($records as $i => $record) {
                $line = $lines->firstWhere('change_no', $record['no']);
                $this->settle($lab->id, $line, $answer['results'][$i] ?? ['result' => 'refused', 'reason' => 'No answer.']);
                $sent++;
            }
        }

        return $sent;
    }

    /** Entries made while this computer's clock was ahead would otherwise stay "newest" for ever. */
    private function correctTimes(int $labId): void
    {
        $now = Laptop::nowMs();
        foreach (DB::table('sync_records')->where('lab_id', $labId)->where('pending', true)->select('id', 'times', 'deleted_ms')->lazyById(500) as $line) {
            $times = json_decode($line->times, true);
            if (max($times) > $now + 2000 || $line->deleted_ms > $now + 2000) {
                DB::table('sync_records')->where('id', $line->id)->update([
                    'times' => json_encode(array_map(fn ($t) => min($t, $now), $times)),
                    'deleted_ms' => $line->deleted_ms === null ? null : min($line->deleted_ms, $now),
                ]);
            }
        }
    }

    private function settle(int $labId, object $line, array $answer): void
    {
        // Changed again while it was on its way: it stays in the queue.
        $unchanged = DB::table('sync_records')->where('id', $line->id)->where('change_no', $line->change_no);

        switch ($answer['result']) {
            case 'refused':
                $unchanged->update(['problem' => Str::limit($answer['reason'] ?? 'Unknown reason.', 250)]);
                break;
            case 'need':
                foreach ($answer['need'] as $need) {
                    $parent = DB::table('sync_records')->where(['lab_id' => $labId, 'type' => $need['type'], 'sync_id' => $need['id']])->first();
                    if ($parent?->row_id) {
                        $this->merger->keepAlive($labId, $parent, [$parent]);
                    } else {
                        $unchanged->update(['problem' => 'What this entry belongs to was deleted.']);
                    }
                }
                break;
            case 'revived':
                $unchanged->update(['pending' => false, 'problem' => null]);
                // It had been deleted on the website, and with it everything in it.
                foreach ($this->log->family($line->type, (int) $line->row_id) as $member) {
                    if ($member->id !== $line->id) {
                        $this->log->write($member->id, $labId, []);
                    }
                }
                break;
            default:
                $unchanged->update(['pending' => false, 'problem' => null]);
        }
    }

    private function pull(Lab $lab): int
    {
        $received = 0;
        $later = [];
        $started = null;
        do {
            $answer = $this->read($this->attempt(fn () => $this->http(120)->get($this->url('pull'), ['cursor' => Laptop::get('cursor', '0:0')])));
            $started ??= $answer['now'];
            $now = [];
            foreach ($answer['records'] as $record) {
                unset($record['no']);
                $now[] = $record;
                $received++;
            }
            $later = [...$later, ...$this->take($lab, $now)];
            // Only move on when nothing is left over, so an interrupted sync starts again before it.
            Laptop::put($later ? ['left' => $answer['left']] : ['cursor' => $answer['cursor'], 'left' => $answer['left']]);
            $cursor = $answer['cursor'];
            if ($later && $answer['left'] > 0) {
                // The missing parent is in a later page: read on from a position kept in memory.
                [$more, $cursor, $count] = $this->readOn($lab, $cursor);
                $received += $count;
                $later = $this->take($lab, [...$later, ...$more]);
                break;
            }
        } while ($answer['left'] > 0);

        $later = $this->take($lab, $later);
        foreach ($later as $record) {
            logger()->warning('Offline sync: an entry was left out because what it belongs to is missing.', ['type' => $record['type'], 'id' => $record['id']]);
        }
        Laptop::put(['cursor' => $cursor, 'since' => $started, 'left' => 0]);

        return $received;
    }

    /** @return array{0: list<array>, 1: string, 2: int} records still waiting for their parent, position, how many came */
    private function readOn(Lab $lab, string $cursor): array
    {
        $later = [];
        $count = 0;
        do {
            $answer = $this->read($this->attempt(fn () => $this->http(120)->get($this->url('pull'), ['cursor' => $cursor])));
            $count += count($answer['records']);
            $later = [...$later, ...$this->take($lab, $answer['records'])];
            $cursor = $answer['cursor'];
            Laptop::put(['left' => $answer['left']]);
        } while ($answer['left'] > 0);

        return [$later, $cursor, $count];
    }

    /** @return list<array> records whose parent has not arrived yet */
    private function take(Lab $lab, array $records): array
    {
        do {
            $before = count($records);
            $records = array_values(array_filter($records, function (array $record) use ($lab) {
                unset($record['no']);
                $answer = $this->merger->apply($lab, $record);
                if ($answer['result'] === 'refused') {
                    logger()->warning('Offline sync: an entry from the website was not taken.', ['type' => $record['type'], 'id' => $record['id'], 'reason' => $answer['reason']]);
                }
                if ($record['type'] === 'lab') {
                    $lab->refresh();
                }

                return $answer['result'] === 'need';
            }));
        } while ($records && count($records) < $before);

        return $records;
    }

    /** Pictures: the names travel with the records, the files themselves are compared here. */
    private function files(Lab $lab): void
    {
        $paths = $this->filesInUse($lab);
        $open = false;

        foreach (array_chunk($paths, 400) as $chunk) {
            $missing = $this->read($this->attempt(fn () => $this->http(60)->post($this->url('files/missing'), ['paths' => $chunk])))['missing'];
            foreach ($missing as $path) {
                if (LabFiles::disk()->exists($path)) {
                    $answer = $this->attempt(fn () => $this->http(120)->attach('file', LabFiles::disk()->get($path), basename($path))->post($this->url('files'), ['path' => $path]));
                    $open = $open || $answer->serverError();
                }
            }
            foreach (array_diff($chunk, $missing) as $path) {
                if (! LabFiles::disk()->exists($path) && (LabFiles::parse($path)[0] ?? null) === $lab->id) {
                    $answer = $this->attempt(fn () => $this->http(120)->get($this->url('files/'.$path)));
                    $answer->successful() ? LabFiles::disk()->put($path, $answer->body()) : $open = true;
                }
            }
        }
        Laptop::put(['files_open' => $open]);
    }

    /** @return list<string> */
    private function filesInUse(Lab $lab): array
    {
        $paths = Merger::filesOf('lab', $lab->refresh());
        foreach (['patient' => 'picture_path', 'template' => 'layout_json', 'module' => 'payload_json'] as $type => $column) {
            foreach (SyncTypes::model($type)::query()->withoutGlobalScopes()->where('lab_id', $lab->id)->whereNotNull($column)->select('id', $column)->lazyById(500) as $row) {
                $paths = [...$paths, ...Merger::filesIn($column, $row->getAttributes()[$column])];
            }
        }

        return array_values(array_unique($paths));
    }

    /** What the website says about the clinic: PIN, suspension, clock. */
    private function learn(array $hello): void
    {
        $here = (int) now()->valueOf();
        $offset = abs($hello['now'] - $here) > 2000 ? $hello['now'] - $here : 0;
        Laptop::put(['clock_offset' => $offset, 'last_contact_ms' => $hello['now'], 'latest_seen_ms' => $hello['now'], 'package' => $hello['package']]);

        $lab = Lab::findOrFail($hello['lab']['id']);
        $this->log->quietly(fn () => $lab->forceFill(collect($hello['lab'])->only('slug', 'code', 'is_active', 'subscription_ends_at')->all())->saveQuietly());
        OfflineClinic::updateOrCreate(['lab_id' => $lab->id], ['pin_hash' => $hello['pin_hash']]);

        // The PIN page signs in the clinic's own account; it arrives with the first download.
        if (! User::where('lab_id', $lab->id)->where('role', Role::LabAdmin->value)->exists()) {
            Laptop::put(['ready' => false]);
        }
    }

    private function waiting(int $labId)
    {
        // Parents first: clients before their sessions, sessions before their results.
        $order = 'case type '.implode(' ', array_map(fn ($i, $type) => "when '{$type}' then {$i}", range(0, count(SyncTypes::ALL) - 1), array_keys(SyncTypes::ALL))).' end';

        return DB::table('sync_records')->where('lab_id', $labId)->where('pending', true)->whereNull('problem')
            ->orderByRaw($order)->orderBy('id')->limit(self::BATCH)->get();
    }

    /** As many records as fit in one request. */
    private function fit(array $records, $lines): array
    {
        $bytes = 0;
        foreach ($records as $i => $record) {
            $bytes += strlen(json_encode($record));
            if ($i > 0 && $bytes > self::BATCH_BYTES) {
                $keep = array_slice($records, 0, $i);
                $numbers = array_column($keep, 'no');

                return [$keep, $lines->filter(fn ($line) => in_array((int) $line->change_no, $numbers, true))->values()];
            }
        }

        return [$records, $lines];
    }

    private function url(string $path): string
    {
        return Laptop::get('address').'/'.implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private function http(int $seconds = 30): PendingRequest
    {
        return Http::withToken(Crypt::decryptString(Laptop::get('token')))->acceptJson()
            ->withHeaders(['X-Sync-Format' => (string) SyncTypes::FORMAT])->connectTimeout(8)->timeout($seconds);
    }

    /** @param  callable(): Response  $request */
    private function attempt(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new SyncProblem('No internet connection.', 'offline');
        }
    }

    private function read(Response $response): array
    {
        $body = null;
        try {
            $body = $response->json();
        } catch (Throwable) {
            // handled below
        }
        if ($response->successful() && is_array($body)) {
            return $body;
        }
        // A Wi-Fi sign-in page answers too, but not in OtoCloud's own words.
        $message = is_array($body) ? ($body['message'] ?? null) : null;

        throw match (true) {
            $response->status() === 426 => new SyncProblem('OtoCloud on this laptop is being updated. It syncs again after that.', 'update'),
            $response->status() === 401 && $message !== null => new SyncProblem($message, 'disconnected'),
            $message !== null && $response->clientError() => new SyncProblem($message, 'refused'),
            $response->successful() || $response->redirect() || $response->clientError() => new SyncProblem('No internet connection.', 'offline'),
            default => new SyncProblem('The website does not answer properly. OtoCloud tries again by itself.', 'server'),
        };
    }
}
