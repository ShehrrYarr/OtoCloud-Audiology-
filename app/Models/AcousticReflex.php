<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcousticReflex extends Model
{
    use BelongsToLab, HasFactory;

    public const FREQUENCIES = [500, 1000, 2000, 4000];

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['absent' => false];

    protected $fillable = ['lab_id', 'audiology_session_id', 'ear', 'mode', 'frequency_hz', 'threshold_db', 'absent'];

    protected function casts(): array
    {
        return [
            'frequency_hz' => 'integer',
            'threshold_db' => 'integer',
            'absent' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AudiologySession::class, 'audiology_session_id');
    }
}
