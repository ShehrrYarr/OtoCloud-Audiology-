<?php

namespace App\Offline;

use App\Models\OfflineClinic;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Notes which records changed and when, field by field, so the laptop and the website can
 * exchange only what is new. On the website this runs only for labs that have a laptop.
 *
 * It listens to model events: code that changes synced records in bulk (Model::where()->update())
 * would go unnoticed, so load the models and save or delete them one by one.
 */
class ChangeLog
{
    private int $quiet = 0;

    /** @var array<int, bool> */
    private array $tracked = [];

    /** Called once at start-up. */
    public static function listen(): void
    {
        foreach (SyncTypes::ALL as $type) {
            foreach (['creating', 'updating', 'deleting'] as $event) {
                $type['model']::$event(fn (Model $model) => app(self::class)->ensureAllowed($model, $event === 'updating'));
            }
            // Not "saved": that also fires when nothing changed.
            $type['model']::created(fn (Model $model) => app(self::class)->saved($model, true));
            $type['model']::updated(fn (Model $model) => app(self::class)->saved($model, false));
            $type['model']::deleted(fn (Model $model) => app(self::class)->deleted($model));
        }
    }

    /**
     * Changes made in here came from the other side and are not noted again.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function quietly(Closure $callback): mixed
    {
        $this->quiet++;
        try {
            return $callback();
        } finally {
            $this->quiet--;
        }
    }

    public function tracks(?int $labId): bool
    {
        if ($labId === null) {
            return false;
        }

        return Laptop::is() || ($this->tracked[$labId] ??= OfflineClinic::where('lab_id', $labId)->whereNotNull('set_up_at')->exists());
    }

    public function forget(): void
    {
        $this->tracked = [];
    }

    public function ensureAllowed(Model $model, bool $updating): void
    {
        // Things that stay on this computer, such as when a connection was last used, are no entries.
        if ($updating && ! array_intersect(array_keys($model->getDirty()), SyncTypes::columns(SyncTypes::typeOf($model)))) {
            return;
        }
        if ($this->quiet === 0 && Laptop::isExpired()) {
            throw new OfflineTooLong;
        }
    }

    public function saved(Model $model, bool $created): void
    {
        $type = SyncTypes::typeOf($model);
        $labId = $this->labOf($type, $model);
        if ($this->quiet || ! $this->tracks($labId)) {
            return;
        }

        $changed = $created
            ? null
            : array_values(array_intersect(array_keys($model->getChanges()), SyncTypes::columns($type)));
        if ($changed === []) {
            return;
        }

        DB::transaction(function () use ($type, $labId, $model, $changed) {
            $now = Laptop::nowMs();
            $record = $this->record($type, $model->getKey());
            $natural = SyncTypes::ALL[$type]['natural'] ?? [];

            // The point moved to another frequency: to the other side that is a different point.
            if ($record && $changed && array_intersect($changed, $natural)) {
                $id = $this->naturalId($type, $labId, $model);
                if ($id !== null && $id !== $record->sync_id) {
                    $this->write($record->id, $labId, ['row_id' => null, 'deleted_ms' => $now]);
                    $record = null;
                }
            }

            if (! $record) {
                $this->register($type, $labId, $model, $now, true);

                return;
            }

            $times = json_decode($record->times, true);
            foreach ($changed ?? [] as $column) {
                // Never before the change it replaces, even if a clock was set back.
                $times[$column] = max($now, ($times[$column] ?? $times['*']) + 1);
            }
            if ($changed === null) {
                $times = ['*' => $now];
            }
            $this->write($record->id, $labId, ['times' => json_encode($times), 'deleted_ms' => null]);
        });
    }

    public function deleted(Model $model): void
    {
        $type = SyncTypes::typeOf($model);
        $labId = $this->labOf($type, $model);
        if ($this->quiet || $type === 'lab' || ! $this->tracks($labId)) {
            return;
        }

        DB::transaction(function () use ($type, $labId, $model) {
            if ($record = $this->record($type, $model->getKey())) {
                $this->write($record->id, $labId, ['row_id' => null, 'deleted_ms' => Laptop::nowMs()]);
            }
        });
    }

    /** The bookkeeping line of a row, if it has one. */
    public function record(string $type, int $rowId): ?object
    {
        return DB::table('sync_records')->where('type', $type)->where('row_id', $rowId)->first();
    }

    /** The permanent number of a row; given now if it has none yet. */
    public function idOf(string $type, int $labId, int $rowId): ?string
    {
        if ($record = $this->record($type, $rowId)) {
            return $record->sync_id;
        }
        $model = SyncTypes::model($type)::query()->withoutGlobalScopes()->where(SyncTypes::labColumn($type), $labId)->find($rowId);

        return $model ? $this->register($type, $labId, $model, (int) ($model->updated_at ?? now())->valueOf(), false) : null;
    }

    /** Starts the bookkeeping of a row. A deleted record with the same natural number comes back to life. */
    public function register(string $type, int $labId, Model $model, int $time, bool $changed): string
    {
        $id = $this->naturalId($type, $labId, $model);
        $same = $id === null ? null : DB::table('sync_records')->where(['lab_id' => $labId, 'type' => $type, 'sync_id' => $id])->first();

        if ($same && $same->row_id !== null && (int) $same->row_id !== (int) $model->getKey()) {
            [$id, $same] = [null, null]; // a second row with the same identity: it gets a number of its own
        }
        $values = ['row_id' => $model->getKey(), 'times' => json_encode(['*' => max($time, ($same->deleted_ms ?? 0) + 1)]), 'deleted_ms' => null];

        if ($same) {
            $this->write($same->id, $labId, $values);

            return $same->sync_id;
        }

        $id ??= (string) Str::uuid7();
        DB::table('sync_records')->insert([
            'lab_id' => $labId, 'type' => $type, 'sync_id' => $id, 'change_no' => $this->nextNo($labId),
            'pending' => Laptop::is() && $changed, ...$values,
        ]);

        return $id;
    }

    /** Changes a bookkeeping line and puts it at the end of the list of changes. */
    public function write(int $recordId, int $labId, array $values): void
    {
        DB::table('sync_records')->where('id', $recordId)->update([
            'change_no' => $this->nextNo($labId), 'pending' => Laptop::is(), 'problem' => null, ...$values,
        ]);
    }

    /**
     * The next number in the lab's list of changes. The counter's row stays locked until the
     * transaction ends, so a reader never sees a higher number before a lower one.
     */
    public function nextNo(int $labId): int
    {
        return DB::transaction(function () use ($labId) {
            DB::table('sync_counters')->insertOrIgnore(['lab_id' => $labId, 'value' => 0]);
            DB::table('sync_counters')->where('lab_id', $labId)->increment('value');

            return (int) DB::table('sync_counters')->where('lab_id', $labId)->value('value');
        });
    }

    /** The row itself and everything below it that is still there, as bookkeeping lines. */
    public function family(string $type, int $rowId): array
    {
        $lines = array_filter([$this->record($type, $rowId)]);
        foreach (SyncTypes::CHILDREN[$type] ?? [] as [$child, $column]) {
            $rows = SyncTypes::model($child)::query()->withoutGlobalScopes()->where($column, $rowId)->pluck('id');
            foreach ($rows as $row) {
                foreach ($this->family($child, $row) as $line) {
                    $lines[$line->id] = $line;
                }
            }
        }

        return array_values($lines);
    }

    private function naturalId(string $type, int $labId, Model $model): ?string
    {
        $columns = SyncTypes::ALL[$type]['natural'] ?? [];
        if (! $columns) {
            return SyncTypes::naturalId($type, []);
        }
        $refs = SyncTypes::refs($type);
        $values = [];
        foreach ($columns as $column) {
            $raw = $model->getAttributes()[$column] ?? null;
            $values[$column] = $raw !== null && isset($refs[$column]) ? $this->idOf($refs[$column], $labId, (int) $raw) : $raw;
        }

        return SyncTypes::naturalId($type, $values);
    }

    private function labOf(string $type, Model $model): ?int
    {
        // Super admins and the platform's own accounts belong to no lab.
        return match (true) {
            $type === 'lab' => $model->getKey(),
            $model instanceof User && $model->isSuperAdmin() => null,
            default => $model->getAttributes()['lab_id'] ?? null,
        };
    }
}
