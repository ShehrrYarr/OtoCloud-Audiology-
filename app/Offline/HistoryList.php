<?php

namespace App\Offline;

use App\Models\SyncHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Older values that lost in a sync, in words, and putting one back. */
class HistoryList
{
    private const NAMES = [
        'lab' => 'Lab settings', 'doctor' => 'Referring doctor', 'user' => 'Portal login', 'template' => 'Report template', 'patient' => 'Client',
        'journal' => 'Journal entry', 'appointment' => 'Appointment', 'session' => 'Session', 'point' => 'Audiogram point',
        'tymp' => 'Tympanogram', 'reflex' => 'Reflex', 'module' => 'Extended test', 'device_test' => 'ABR or OAE test',
    ];

    public function row(SyncHistory $entry): ?Model
    {
        $line = DB::table('sync_records')->where(['lab_id' => $entry->lab_id, 'type' => $entry->type, 'sync_id' => $entry->sync_id])->first();

        return $line?->row_id ? SyncTypes::model($entry->type)::find($line->row_id) : null;
    }

    public function name(SyncHistory $entry): string
    {
        return self::NAMES[$entry->type] ?? $entry->type;
    }

    /** Whose record it is, e.g. the client's name. */
    public function owner(SyncHistory $entry, ?Model $row): ?string
    {
        return match (true) {
            ! $row => 'deleted meanwhile',
            in_array($entry->type, ['doctor', 'user', 'template'], true) => $row->name,
            $entry->type === 'patient' => $row->full_name,
            in_array($entry->type, ['journal', 'appointment', 'session', 'tymp', 'device_test'], true) => $row->patient()->first()?->full_name,
            in_array($entry->type, ['point', 'reflex', 'module'], true) => $row->session()->first()?->patient()->first()?->full_name,
            default => null,
        };
    }

    public function field(SyncHistory $entry): string
    {
        return ['settings_json' => 'Report settings', 'report_json' => 'Report text', 'payload_json' => 'Results', 'review_json' => 'Marks and result',
            'layout_json' => 'Layout', 'db_hl' => 'Level (dB)', 'referring_doctor_id' => 'Referred by', 'patient_id' => 'Client',
        ][$entry->field] ?? Str::ucfirst(str_replace('_', ' ', preg_replace('/_(json|path|id)$/', '', $entry->field)));
    }

    public function value(SyncHistory $entry, ?string $value): string
    {
        return match (true) {
            $value === null || $value === '' => '(empty)',
            str_ends_with($entry->field, '_json') => '(several values)',
            str_ends_with($entry->field, '_path') => '(picture)',
            str_ends_with($entry->field, '_id') && $entry->field !== 'person_id' => $entry->field === 'referring_doctor_id' ? (\App\Models\Doctor::find($value)?->name ?? '(deleted)') : '(another entry)',
            default => Str::limit($value, 120),
        };
    }

    /** Puts the older value back, as an ordinary change made now. */
    public function restore(SyncHistory $entry): bool
    {
        $row = $this->row($entry);
        if (! $row || $entry->restored_at) {
            return false;
        }
        $row->setRawAttributes([...$row->getAttributes(), $entry->field => $entry->old_value]);
        $row->save();
        $entry->update(['restored_at' => now()]);

        return true;
    }
}
