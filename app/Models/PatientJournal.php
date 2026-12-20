<?php

namespace App\Models;

use App\Enums\JournalEntryType;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientJournal extends Model
{
    use BelongsToLab, HasFactory;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['entry_type' => 'note', 'visible_to_patient' => false];

    protected $fillable = ['lab_id', 'patient_id', 'author_user_id', 'entry_type', 'title', 'body', 'visible_to_patient', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'entry_type' => JournalEntryType::class,
            'visible_to_patient' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
