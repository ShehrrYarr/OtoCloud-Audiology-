<?php

namespace App\Models;

use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\Stimulus;
use App\Enums\Transducer;
use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AudiogramPoint extends Model
{
    use BelongsToLab, HasFactory;

    /** Standard + extended high-frequency audiogram frequencies. */
    public const FREQUENCIES = [125, 250, 500, 750, 1000, 1500, 2000, 3000, 4000, 6000, 8000];

    public const HF_FREQUENCIES = [9000, 10000, 11200, 12500, 14000, 16000, 18000, 20000];

    public const MIN_DB = -10;

    public const MAX_DB = 120;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['transducer' => 'phone', 'stimulus' => 'tone', 'masked' => false, 'curve_type' => 'HL', 'no_response' => false];

    protected $fillable = [
        'lab_id', 'audiology_session_id', 'ear', 'conduction', 'transducer', 'stimulus', 'masked',
        'masking_level_db', 'curve_type', 'frequency_hz', 'db_hl', 'no_response',
    ];

    protected function casts(): array
    {
        return [
            'ear' => Ear::class,
            'conduction' => Conduction::class,
            'transducer' => Transducer::class,
            'stimulus' => Stimulus::class,
            'curve_type' => CurveType::class,
            'masked' => 'boolean',
            'no_response' => 'boolean',
            'frequency_hz' => 'integer',
            'db_hl' => 'integer',
            'masking_level_db' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AudiologySession::class, 'audiology_session_id');
    }
}
