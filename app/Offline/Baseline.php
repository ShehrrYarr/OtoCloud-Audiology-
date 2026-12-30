<?php

namespace App\Offline;

use App\Models\Lab;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gives every existing record of a lab its permanent number, before the lab's first laptop downloads them. */
class Baseline
{
    public function __construct(private ChangeLog $log) {}

    public function build(Lab $lab): void
    {
        $parents = [];
        foreach (array_keys(SyncTypes::ALL) as $type) {
            $known = DB::table('sync_records')->where('lab_id', $lab->id)->where('type', $type)->whereNotNull('row_id')->pluck('sync_id', 'row_id')->all();
            $taken = array_flip($known);

            SyncTypes::model($type)::query()->withoutGlobalScopes()->where(SyncTypes::labColumn($type), $lab->id)
                ->chunkById(500, function ($rows) use ($lab, $type, &$known, &$taken, $parents) {
                    $lines = [];
                    foreach ($rows as $row) {
                        if (isset($known[$row->id])) {
                            continue;
                        }
                        $values = $row->getAttributes();
                        foreach (SyncTypes::refs($type) as $column => $target) {
                            $values[$column] = $parents[$target][$values[$column] ?? 0] ?? null;
                        }
                        $id = SyncTypes::naturalId($type, $values);
                        $id = $id === null || isset($taken[$id]) ? (string) Str::uuid7() : $id;
                        $known[$row->id] = $id;
                        $taken[$id] = true;
                        $lines[] = [
                            'lab_id' => $lab->id, 'type' => $type, 'row_id' => $row->id, 'sync_id' => $id, 'pending' => false,
                            'times' => json_encode(['*' => (int) Carbon::parse($values['updated_at'] ?? $values['created_at'] ?? now())->valueOf()]),
                        ];
                    }
                    if ($lines) {
                        // One number for the whole piece is enough: they are sent in the order they were written.
                        $no = $this->log->nextNo($lab->id);
                        DB::table('sync_records')->insertOrIgnore(array_map(fn ($line) => [...$line, 'change_no' => $no], $lines));
                    }
                });
            $parents[$type] = $known;
        }
    }
}
