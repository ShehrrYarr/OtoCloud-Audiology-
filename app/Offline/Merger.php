<?php

namespace App\Offline;

use App\DeviceTests\DeviceTestInbox;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\AudiologySession;
use App\Models\Doctor;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\PossibleDouble;
use App\Models\User;
use App\Services\PersonIdGenerator;
use App\Support\LabFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Takes one record from the other side into this database. Used by the website for what a
 * laptop sends and by the laptop for what the website sends.
 *
 * Every field carries the time of its last change. The newer value of each field stays, so
 * changes to different things are both kept. On the website a value that loses although it was
 * changed since the last sync goes to sync_history. Taking the same record twice changes nothing.
 */
class Merger
{
    /** This record was needed by a newer entry although it had been deleted. */
    private const ALIVE = '_alive';

    /** Set while a laptop sends: everything changed here after this moment is unknown to it. */
    private int $since = PHP_INT_MAX;

    public function __construct(private ChangeLog $log, private DoubleFinder $doubles) {}

    /** @return array{result: 'ok'|'kept'|'revived'|'need'|'refused', need?: list<array{type: string, id: string}>, reason?: string} */
    public function apply(Lab $lab, array $in, ?int $since = null): array
    {
        $this->since = $since ?? PHP_INT_MAX;

        try {
            $this->check($lab, $in);
            // A time from the future (a wrong clock) would win for ever. Two seconds are normal between computers.
            $now = Laptop::nowMs() + 2000;
            $in['times'] = array_map(fn (int $t) => min($t, $now), $in['times']);
            $in['deleted'] = isset($in['deleted']) ? min($in['deleted'], $now) : null;

            return DB::transaction(fn () => $this->log->quietly(
                fn () => ($in['deleted'] ?? null) !== null ? $this->delete($lab, $in) : $this->save($lab, $in)
            ));
        } catch (Refused $e) {
            return ['result' => 'refused', 'reason' => $e->getMessage()];
        } catch (QueryException $e) {
            report($e);

            return ['result' => 'refused', 'reason' => 'The entry could not be saved.'];
        }
    }

    private function save(Lab $lab, array $in): array
    {
        $type = $in['type'];
        $line = $this->line($lab->id, $type, $in['id']);

        // Joined with another record earlier: what comes for it belongs to that one now.
        $joined = $line?->merged_into !== null;
        while ($line?->merged_into !== null) {
            $line = $this->line($lab->id, $type, $line->merged_into);
        }

        $revived = false;
        if ($line && $line->row_id === null) {
            if ($joined || max($in['times']) <= $line->deleted_ms) {
                return ['result' => 'ok']; // deleted here after its last change there
            }
            $revived = true;
        }

        [$refs, $need] = $this->resolveRefs($lab, $type, $in['refs'] ?? []);
        if ($need) {
            return ['result' => 'need', 'need' => $need];
        }
        $values = [...$in['fields'], ...$refs];
        if ($type === 'lab') {
            $values['settings_json'] = TemplateKeys::toLocal($values['settings_json'] ?? null, fn (string $id) => $this->line($lab->id, 'template', $id)?->row_id);
        }

        $row = $line && ! $revived ? SyncTypes::model($type)::query()->withoutGlobalScopes()->find($line->row_id) : null;
        if ($type === 'lab') {
            $row = $lab;
        }
        if (! $row && $line && ! $revived) {
            $revived = true; // the row vanished with a record above it
        }

        if (! $row) {
            if (! $revived && ! Laptop::is() && ($same = $this->sameRecord($lab, $type, $values))) {
                return $this->join($lab, $type, $in, $values, $same);
            }

            return $this->create($lab, $type, $in, $values, $line, $revived);
        }

        return $this->update($lab, $type, $in, $values, $row, $line, $joined);
    }

    private function create(Lab $lab, string $type, array $in, array $values, ?object $line, bool $revived): array
    {
        $model = SyncTypes::model($type);
        /** @var Model $row */
        $row = new $model;
        $row->setRawAttributes(['lab_id' => $lab->id, ...$values]);
        if ($type === 'user') {
            $this->prepareNewUser($row);
        }
        $times = $in['times'];
        $this->avoidClashes($lab, $type, $row, $times);
        $this->checkValues($type, $row);
        $row->saveQuietly();
        $this->afterwards($type, $row, null);

        $this->store($lab->id, $type, $line, $in['id'], $row->getKey(), $times);
        if ($type === 'patient' && ! $revived && ! Laptop::is()) {
            $this->doubles->note($row);
        }

        return ['result' => $revived ? 'revived' : 'ok'];
    }

    private function update(Lab $lab, string $type, array $in, array $values, Model $row, ?object $line, bool $joined): array
    {
        $mine = $line ? json_decode($line->times, true) : ['*' => 0];
        $theirs = $in['times'];
        $current = $row->getAttributes();
        $take = $lost = [];
        $times = $mine;

        foreach ($values as $column => $value) {
            if ($column === 'created_at') {
                continue;
            }
            // For a joined record only what was really changed there counts, not its first values.
            $their = $joined ? ($theirs[$column] ?? 0) : ($theirs[$column] ?? $theirs['*']);
            $my = $mine[$column] ?? $mine['*'];
            if ($joined && in_array($column, ['person_id', 'previous_ids'], true)) {
                continue;
            }
            $differs = ! $this->same($row, $column, $current[$column] ?? null, $value);

            // At the very same moment the website's value counts.
            if ($their > $my || ($their === $my && $differs && Laptop::is())) {
                $times[$column] = $their;
                if ($differs) {
                    $take[$column] = $value;
                    if ($my > $this->since) {
                        $lost[] = [$column, $current[$column] ?? null, $value, 'website', $my];
                    }
                }
            } elseif ($differs && $their < $my && $their > $this->since) {
                $lost[] = [$column, $value, $current[$column] ?? null, 'laptop', $their];
            }
        }
        if (isset($theirs[self::ALIVE])) {
            $times[self::ALIVE] = max($times[self::ALIVE] ?? 0, $theirs[self::ALIVE]);
        }

        if ($take) {
            if ($type === 'user') {
                $take = $this->allowedForUser($row, $take);
            }
            $before = clone $row;
            $row->setRawAttributes([...$current, ...$take]);
            $this->avoidClashes($lab, $type, $row, $times);
            $this->checkValues($type, $row);
            $row->saveQuietly();
            $this->afterwards($type, $row, $before);
            if (! $lost) {
                $this->removeUnused($lab, $type, $before, $row);
            }
        }
        foreach ($lost as [$column, $old, $kept, $from, $at]) {
            $this->remember($lab->id, $type, $line->sync_id ?? $in['id'], $column, $old, $kept, $from, $at);
        }
        if ($times != $mine) {
            $this->store($lab->id, $type, $line, $in['id'], $row->getKey(), $times);
        }
        if ($type === 'device_test' && ! Laptop::is()) {
            $this->dropEmptySession($row, $current['audiology_session_id'], (bool) $current['session_created']);
            $this->dropEmptySession($row, $values['audiology_session_id'], (bool) $values['session_created']);
        }

        return ['result' => 'ok'];
    }

    private function delete(Lab $lab, array $in): array
    {
        $type = $in['type'];
        $line = $this->line($lab->id, $type, $in['id']);
        $target = ($in['merged_into'] ?? null) ? $this->line($lab->id, $type, $in['merged_into']) : null;
        if (($in['merged_into'] ?? null) && $line?->row_id && ! $target?->row_id) {
            return ['result' => 'need', 'need' => [['type' => $type, 'id' => $in['merged_into']]]];
        }

        if (! $line) {
            $this->store($lab->id, $type, null, $in['id'], null, ['*' => $in['deleted']], $in['deleted'], $in['merged_into'] ?? null);

            return ['result' => 'ok'];
        }
        if ($line->merged_into !== null || $line->row_id === null) {
            return ['result' => 'ok'];
        }

        $row = SyncTypes::model($type)::query()->withoutGlobalScopes()->find($line->row_id);
        if ($row instanceof User && $row->isLabAdmin()) {
            throw new Refused('The clinic\'s own account cannot be deleted here.');
        }

        if ($target?->row_id) {
            $this->repoint($type, (int) $line->row_id, (int) $target->row_id);
        } elseif ($row) {
            // Something was added or changed here after it was deleted there: keep it, with everything in it.
            $family = $this->log->family($type, $row->getKey());
            $latest = max(array_map(fn ($l) => max(json_decode($l->times, true)), $family) ?: [0]);
            if ($latest > $in['deleted']) {
                $this->keepAlive($lab->id, $line, $family);

                return ['result' => 'kept'];
            }
        }

        if ($row) {
            $row->deleteQuietly();
            if ($row instanceof AudiologySession) {
                Patient::refreshLastSessionAt($row->patient_id);
            }
            if (! $target) {
                $this->removeUnused($lab, $type, $row, null);
            }
        }
        $this->store($lab->id, $type, $line, $in['id'], null, json_decode($line->times, true), $in['deleted'], $in['merged_into'] ?? null);

        return ['result' => 'ok'];
    }

    /** Sends a record and everything below it to the other side again, newer than its deletion there. */
    public function keepAlive(int $labId, object $line, ?array $family = null): void
    {
        foreach ($family ?? $this->log->family($line->type, (int) $line->row_id) as $member) {
            $times = json_decode($member->times, true);
            $times[self::ALIVE] = Laptop::nowMs();
            $this->log->write($member->id, $labId, ['times' => json_encode($times)]);
        }
    }

    /** What pointed to a joined record points to the one that stayed. */
    public function repoint(string $type, int $from, int $to): void
    {
        foreach (SyncTypes::ALL as $child => $definition) {
            foreach ($definition['refs'] ?? [] as $column => $target) {
                if ($target === $type) {
                    DB::table((new $definition['model'])->getTable())->where($column, $from)->update([$column => $to]);
                }
            }
        }
        if ($type === 'patient') {
            Patient::refreshLastSessionAt($to);
        }
    }

    /** The website already has this doctor or client under another number. */
    private function sameRecord(Lab $lab, string $type, array $values): ?Model
    {
        return match ($type) {
            'patient' => $this->doubles->certain($lab->id, $values),
            'doctor' => Doctor::withoutGlobalScopes()->where('lab_id', $lab->id)->where('search_key', $values['search_key'] ?? '')->get()
                ->first(fn (Doctor $d) => collect(['specialty', 'hospital', 'city', 'phone', 'email'])
                    ->every(fn ($c) => ! ($values[$c] ?? null) || ! $d->getAttributes()[$c] || $values[$c] === $d->getAttributes()[$c])),
            default => null,
        };
    }

    /** Fills the gaps of the existing record and lets everything for the new one go to it. */
    private function join(Lab $lab, string $type, array $in, array $values, Model $existing): array
    {
        $existingId = $this->log->idOf($type, $lab->id, $existing->getKey());
        $this->fillGaps($lab, $type, $existing, $values);
        $this->store($lab->id, $type, null, $in['id'], null, $in['times'], Laptop::nowMs(), $existingId);

        return ['result' => 'ok'];
    }

    /** Copies values the kept record does not have. For clients also the other number and portal account. */
    public function fillGaps(Lab $lab, string $type, Model $kept, array $values): void
    {
        $has = $kept->getAttributes();
        $new = [];
        foreach ($values as $column => $value) {
            if ($value !== null && ($has[$column] ?? null) === null && ! in_array($column, ['previous_ids', 'archived_at', 'created_at'], true)) {
                $new[$column] = $value;
            }
        }
        if ($type === 'patient') {
            $numbers = array_filter(explode(',', ($has['previous_ids'] ?? '').','.($values['previous_ids'] ?? '').','.$values['person_id']));
            $numbers = array_diff(array_unique($numbers), [$has['person_id']]);
            if ($numbers) {
                $new['previous_ids'] = Str::limit(','.implode(',', $numbers).',', 255, '');
            }
            if (($values['user_id'] ?? null) && ($has['user_id'] ?? null)) {
                $this->dropAccount($lab, (int) $values['user_id']);
            }
        }
        if ($new) {
            $kept->setRawAttributes([...$has, ...$new]);
            $kept->saveQuietly();
        }
        // Always sent again, so the laptop has it before it moves its own entries over.
        $line = $this->log->record($type, $kept->getKey());
        $times = json_decode($line->times, true);
        foreach (array_keys($new) as $column) {
            $times[$column] = Laptop::nowMs();
        }
        $this->log->write($line->id, $lab->id, ['times' => json_encode($times)]);
    }

    /** The kept client has a portal account already, so the other one is not needed. */
    private function dropAccount(Lab $lab, int $userId): void
    {
        $user = User::where('lab_id', $lab->id)->whereKey($userId)->where('role', Role::Customer->value)->first();
        if ($user && $line = $this->log->record('user', $user->id)) {
            $this->log->write($line->id, $lab->id, ['row_id' => null, 'deleted_ms' => Laptop::nowMs()]);
        }
        $this->log->quietly(fn () => $user?->delete());
    }

    /** @return array{0: array<string, ?int>, 1: list<array{type: string, id: string}>} */
    private function resolveRefs(Lab $lab, string $type, array $sent): array
    {
        $refs = $need = [];
        foreach (SyncTypes::refs($type) as $column => $target) {
            $id = $sent[$column] ?? null;
            if ($id === null) {
                $refs[$column] = null;

                continue;
            }
            $line = $this->line($lab->id, $target, $id);
            while ($line?->merged_into !== null) {
                $line = $this->line($lab->id, $target, $line->merged_into);
            }
            $exists = $line?->row_id && SyncTypes::model($target)::query()->withoutGlobalScopes()->whereKey($line->row_id)->exists();
            if ($exists) {
                $refs[$column] = (int) $line->row_id;
            } elseif ($line && $line->row_id === null && in_array($target, ['user', 'doctor'], true)) {
                $refs[$column] = null; // the doctor or account was deleted meanwhile
            } else {
                $need[] = ['type' => $target, 'id' => $id];
            }
        }
        foreach (SyncTypes::ALL[$type]['required'] ?? [] as $column) {
            if (($sent[$column] ?? null) === null) {
                throw new Refused('The entry belongs to nothing.');
            }
        }

        return [$refs, $need];
    }

    private function prepareNewUser(User $user): void
    {
        $values = $user->getAttributes();
        if (! Laptop::is() && ($values['role'] ?? null) !== Role::Customer->value) {
            throw new Refused('Only patient accounts can be made on a laptop.');
        }
        // On a laptop nobody signs in with a password, so none is stored there.
        $user->setRawAttributes([...$values, 'password' => $values['password'] ?? bcrypt(Str::random(40)), 'is_demo' => false]);
    }

    /** The website never takes a new role, or the lab admin's own details, from a laptop. */
    private function allowedForUser(User $user, array $take): array
    {
        if (Laptop::is()) {
            return $take;
        }
        unset($take['role']);

        return $user->isCustomer() ? $take : array_intersect_key($take, ['hearing_scale' => 1]);
    }

    /** Values that must be unique in a lab but were given to two records while there was no internet. */
    private function avoidClashes(Lab $lab, string $type, Model $row, array &$times): void
    {
        $holder = fn (string $column) => ($row->getAttributes()[$column] ?? null) === null ? null : $row::query()->withoutGlobalScopes()
            ->where('lab_id', $lab->id)->where($column, $row->getAttributes()[$column])
            ->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->first();
        $taken = fn (string $column) => $holder($column) !== null;

        if (Laptop::is()) {
            // The website decides who has the value. The record that has it here makes room; its own
            // value comes from the website too, now or after it was sent.
            $spare = ['patient' => ['person_id' => fn () => '~'.Str::random(12)], 'user' => ['email' => null, 'phone' => null, 'cnic' => null], 'appointment' => ['reference' => fn () => '~'.Str::random(12)]];
            foreach ($spare[$type] ?? [] as $column => $value) {
                if ($other = $holder($column)) {
                    DB::table($other->getTable())->where('id', $other->getKey())->update([$column => $value ? $value() : null]);
                    // Asked for again, in case it is not among the records that are arriving now.
                    if ($line = $this->log->record($type, $other->getKey())) {
                        DB::table('sync_records')->where('id', $line->id)->update(['pending' => true, 'change_no' => $this->log->nextNo($lab->id)]);
                    }
                }
            }

            return;
        }
        $set = function (array $new) use ($row, &$times) {
            $row->setRawAttributes([...$row->getAttributes(), ...$new]);
            foreach (array_keys($new) as $column) {
                $times[$column] = Laptop::nowMs();
            }
        };

        // "~…" is what a laptop puts in place of a value it had to give up (above).
        $gaveUp = fn (string $column) => str_starts_with((string) ($row->getAttributes()[$column] ?? ''), '~');
        if ($type === 'patient' && ($gaveUp('person_id') || $taken('person_id'))) {
            $numbers = array_filter(explode(',', ($row->getAttributes()['previous_ids'] ?? '').','.$row->getAttributes()['person_id']), fn ($n) => $n !== '' && $n[0] !== '~');
            $set([
                'person_id' => app(PersonIdGenerator::class)->next($lab->id),
                'previous_ids' => $numbers ? ','.implode(',', array_unique($numbers)).',' : null,
            ]);
        }
        if ($type === 'user') {
            foreach (['email', 'phone', 'cnic'] as $column) {
                if ($taken($column)) {
                    $set([$column => null]);
                }
            }
        }
        if ($type === 'appointment') {
            $reference = $row->getAttributes()['reference'] ?? null;
            if ($gaveUp('reference') || Appointment::withoutGlobalScopes()->where('reference', $reference)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists()) {
                $set(['reference' => Appointment::newReference()]);
            }
        }
    }

    /** Refuses values the pages could not show, e.g. an unknown ear. */
    private function checkValues(string $type, Model $row): void
    {
        try {
            foreach (SyncTypes::ALL[$type]['fields'] as $column) {
                if (array_key_exists($column, $row->getAttributes())) {
                    $value = $row->getAttribute($column);
                    if ($value === null && ($row->getAttributes()[$column] ?? null) !== null && str_ends_with($column, '_json')) {
                        throw new Refused('An entry is damaged.');
                    }
                }
            }
        } catch (Refused $e) {
            throw $e;
        } catch (Throwable) {
            throw new Refused('An entry has a value that OtoCloud does not know.');
        }
    }

    /** The shape of what was sent, before anything is done with it. */
    private function check(Lab $lab, array $in): void
    {
        $times = $in['times'] ?? null;
        $valid = isset(SyncTypes::ALL[$in['type'] ?? '']) && Str::isUuid($in['id'] ?? null)
            && is_array($times) && isset($times['*']) && ! array_filter($times, fn ($t) => ! is_int($t) || $t < 0);
        if (! $valid) {
            throw new Refused('The entry is damaged.');
        }
        $type = $in['type'];
        if (! Laptop::is() && $type === 'helper') {
            throw new Refused('Computers are connected on the website.');
        }
        if (($in['deleted'] ?? null) !== null) {
            if ($type === 'lab' || ! is_int($in['deleted'])) {
                throw new Refused('The entry is damaged.');
            }

            return;
        }
        if (! is_array($in['fields'] ?? null) || array_diff(array_keys($in['fields']), SyncTypes::ALL[$type]['fields'])
            || array_filter($in['fields'], fn ($v) => $v !== null && ! is_scalar($v))) {
            throw new Refused('The entry is damaged.');
        }
        foreach ($in['fields'] as $column => $value) {
            // A file of another lab must never become readable through this one.
            foreach (self::filesIn($column, $value) as $path) {
                if ((LabFiles::parse($path)[0] ?? null) !== $lab->id) {
                    throw new Refused('The entry points to a file of another clinic.');
                }
            }
        }
    }

    /** @return list<string> every lab file a column names */
    public static function filesIn(string $column, mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }
        if (str_ends_with($column, '_path')) {
            return [$value];
        }
        if (! str_ends_with($column, '_json') || ! str_contains($value, 'labs')) {
            return [];
        }
        $found = [];
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            array_walk_recursive($decoded, function ($v) use (&$found) {
                if (is_string($v) && preg_match('#^/*labs/#', $v)) {
                    $found[] = $v;
                }
            });
        }

        return $found;
    }

    /** @return list<string> */
    public static function filesOf(string $type, ?Model $row): array
    {
        return $row ? array_merge(...array_map(
            fn ($column) => self::filesIn($column, $row->getAttributes()[$column] ?? null), SyncTypes::ALL[$type]['fields'])) : [];
    }

    private function removeUnused(Lab $lab, string $type, Model $before, ?Model $after): void
    {
        foreach (array_diff(self::filesOf($type, $before), self::filesOf($type, $after)) as $path) {
            if ((LabFiles::parse($path)[0] ?? null) === $lab->id) {
                DB::afterCommit(fn () => LabFiles::disk()->delete($path));
            }
        }
    }

    private function afterwards(string $type, Model $row, ?Model $before): void
    {
        if ($type === 'session') {
            Patient::refreshLastSessionAt((int) $row->patient_id);
            if ($before && (int) $before->patient_id !== (int) $row->patient_id) {
                Patient::refreshLastSessionAt((int) $before->patient_id);
            }
        }
    }

    /** The same test reached both sides and each started a session for it: the empty one goes. */
    private function dropEmptySession(Model $test, ?int $sessionId, bool $startedForIt): void
    {
        if (! $startedForIt || ! $sessionId || $sessionId === (int) $test->audiology_session_id) {
            return;
        }
        if ($session = AudiologySession::withoutGlobalScopes()->find($sessionId)) {
            $line = $this->log->record('session', $session->id);
            app(DeviceTestInbox::class)->removeIfEmpty($session);
            if ($line && ! AudiologySession::withoutGlobalScopes()->whereKey($session->id)->exists()) {
                $this->log->write($line->id, (int) $test->lab_id, ['row_id' => null, 'deleted_ms' => Laptop::nowMs()]);
            }
        }
    }

    private function same(Model $row, string $column, mixed $a, mixed $b): bool
    {
        if ($a === $b || ($a !== null && $b !== null && (string) $a === (string) $b)) {
            return true;
        }
        if ($a === null || $b === null) {
            return false;
        }
        if (str_ends_with($column, '_json')) {
            return json_decode((string) $a, true) == json_decode((string) $b, true);
        }
        // "2020-01-01" and "2020-01-01 00:00:00", "0.6" and "0.60": databases write them differently.
        if (in_array($row->getCasts()[$column] ?? '', ['date', 'datetime', 'timestamp'], true)) {
            return Carbon::parse($a)->equalTo(Carbon::parse($b));
        }

        return is_numeric($a) && is_numeric($b) && ! str_starts_with((string) $a, '0') && (float) $a === (float) $b
            || is_numeric($a) && is_numeric($b) && str_starts_with($row->getCasts()[$column] ?? '', 'decimal') && (float) $a === (float) $b;
    }

    private function remember(int $labId, string $type, string $id, string $field, mixed $old, mixed $kept, string $from, int $at): void
    {
        if (in_array($field, ['password', 'search_key', 'session_created'], true)) {
            return;
        }
        DB::table('sync_history')->insert([
            'lab_id' => $labId, 'type' => $type, 'sync_id' => $id, 'field' => $field, 'old_value' => $old, 'kept_value' => $kept,
            'old_from' => $from, 'old_changed_at' => Carbon::createFromTimestampMs($at), 'created_at' => now(),
        ]);
    }

    private function line(int $labId, string $type, string $id): ?object
    {
        return DB::table('sync_records')->where(['lab_id' => $labId, 'type' => $type, 'sync_id' => $id])->first();
    }

    private function store(int $labId, string $type, ?object $line, string $id, ?int $rowId, array $times, ?int $deleted = null, ?string $mergedInto = null): void
    {
        $values = [
            'row_id' => $rowId, 'times' => json_encode($times), 'deleted_ms' => $deleted, 'merged_into' => $mergedInto,
            'change_no' => $this->log->nextNo($labId),
        ];
        // On a laptop a record keeps waiting if it also has changes of its own.
        $line
            ? DB::table('sync_records')->where('id', $line->id)->update($values)
            : DB::table('sync_records')->insert(['lab_id' => $labId, 'type' => $type, 'sync_id' => $id, 'pending' => false, ...$values]);
    }
}
