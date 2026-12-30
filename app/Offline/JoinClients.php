<?php

namespace App\Offline;

use App\Models\Lab;
use App\Models\Patient;
use App\Models\PossibleDouble;
use App\Services\AuditLogger;
use App\Support\LabFiles;
use Illuminate\Support\Facades\DB;

/** Joins two entries of the same person: everything of one goes to the other. */
class JoinClients
{
    public function __construct(private ChangeLog $log, private Merger $merger, private AuditLogger $audit) {}

    public function handle(Lab $lab, Patient $kept, Patient $extra): void
    {
        abort_unless($kept->lab_id === $lab->id && $extra->lab_id === $lab->id && ! $kept->is($extra), 404);

        DB::transaction(function () use ($lab, $kept, $extra) {
            $keptId = $this->log->idOf('patient', $lab->id, $kept->id);
            $this->log->idOf('patient', $lab->id, $extra->id);
            $extraLine = $this->log->record('patient', $extra->id);
            $values = $extra->getAttributes();
            $keptHadPicture = $kept->picture_path !== null;

            // The account is unique per client: let go of it before the other client takes it.
            $this->log->quietly(fn () => $extra->forceFill(['user_id' => null])->saveQuietly());
            $this->merger->fillGaps($lab, 'patient', $kept, $values);
            $this->merger->repoint('patient', $extra->id, $kept->id);
            $this->log->quietly(fn () => $extra->delete());
            $this->log->write($extraLine->id, $lab->id, ['row_id' => null, 'deleted_ms' => Laptop::nowMs(), 'merged_into' => $keptId]);

            if ($keptHadPicture && $values['picture_path']) {
                DB::afterCommit(fn () => LabFiles::disk()->delete($values['picture_path']));
            }
            $this->audit->log('patient.joined', $kept, "Clients joined: {$values['person_id']} into {$kept->person_id}, {$kept->full_name}");
        });
    }

    public function differentPeople(PossibleDouble $double): void
    {
        $double->update(['dismissed_at' => now()]);
        $this->audit->log('patient.not_joined', $double->first, 'Marked as different people: '.$double->first->full_name.' and '.$double->second->full_name);
    }
}
