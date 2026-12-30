<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Two clients that may be the same person: found when a laptop's entries arrived. */
class PossibleDouble extends Model
{
    use BelongsToLab;

    protected $fillable = ['lab_id', 'patient_a_id', 'patient_b_id', 'dismissed_at'];

    protected function casts(): array
    {
        return ['dismissed_at' => 'datetime'];
    }

    public function first(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_a_id');
    }

    public function second(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_b_id');
    }

    public static function note(Patient $a, Patient $b): void
    {
        [$low, $high] = $a->id < $b->id ? [$a, $b] : [$b, $a];
        self::firstOrCreate(['patient_a_id' => $low->id, 'patient_b_id' => $high->id], ['lab_id' => $low->lab_id]);
    }
}
