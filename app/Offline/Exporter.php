<?php

namespace App\Offline;

use App\Enums\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Turns bookkeeping lines into what is sent to the other side. */
class Exporter
{
    public function __construct(private ChangeLog $log) {}

    /**
     * @param  Collection<int, object>  $lines  rows of sync_records of one lab
     * @return list<array{type: string, id: string, times: array, deleted: ?int, merged_into: ?string, fields: ?array, refs: ?array, no: int}>
     */
    public function export(int $labId, Collection $lines): array
    {
        $rows = $refs = [];
        foreach ($lines->whereNotNull('row_id')->groupBy('type') as $type => $group) {
            $rows[$type] = SyncTypes::model($type)::query()->withoutGlobalScopes()
                ->where(SyncTypes::labColumn($type), $labId)->whereKey($group->pluck('row_id'))->get()->keyBy('id');
            foreach (SyncTypes::refs($type) as $column => $target) {
                $refs[$target] = [...$refs[$target] ?? [], ...$rows[$type]->map(fn ($row) => $row->getAttributes()[$column])->filter()->values()];
            }
        }
        $ids = [];
        foreach ($refs as $target => $rowIds) {
            foreach (array_chunk(array_unique($rowIds), 500) as $chunk) {
                $ids[$target] = ($ids[$target] ?? []) + DB::table('sync_records')->where('type', $target)->whereIn('row_id', $chunk)->pluck('sync_id', 'row_id')->all();
            }
        }

        $out = [];
        foreach ($lines as $line) {
            $row = $line->row_id === null ? null : ($rows[$line->type][$line->row_id] ?? null);
            if ($line->row_id !== null && ! $row) {
                continue; // went away together with the record above it
            }
            $out[] = [
                'type' => $line->type,
                'id' => $line->sync_id,
                'no' => (int) $line->change_no,
                'times' => json_decode($line->times, true),
                'deleted' => $line->deleted_ms === null ? null : (int) $line->deleted_ms,
                'merged_into' => $line->merged_into,
                'fields' => $row ? $this->fields($line->type, $labId, $row->getAttributes()) : null,
                'refs' => $row ? $this->refs($line->type, $labId, $row->getAttributes(), $ids) : null,
            ];
        }

        return $out;
    }

    private function fields(string $type, int $labId, array $values): array
    {
        $fields = array_intersect_key($values, array_flip(SyncTypes::ALL[$type]['fields']));

        if ($type === 'user' && (! Laptop::is() || $values['role'] !== Role::Customer->value)) {
            // Passwords never leave the website. A laptop only sends the ones that were set on it.
            unset($fields['password']);
        }
        if ($type === 'lab') {
            $fields['settings_json'] = TemplateKeys::toPermanent($fields['settings_json'], fn (int $id) => $this->log->idOf('template', $labId, $id));
        }

        return $fields;
    }

    private function refs(string $type, int $labId, array $values, array $ids): array
    {
        $out = [];
        foreach (SyncTypes::refs($type) as $column => $target) {
            $row = $values[$column];
            $out[$column] = $row === null ? null : ($ids[$target][$row] ?? $this->log->idOf($target, $labId, (int) $row));
        }

        return $out;
    }
}
