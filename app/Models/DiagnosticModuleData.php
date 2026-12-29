<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Payload for one extended test block (Speech, SISI, DPOAE, ...) within a session. */
class DiagnosticModuleData extends Model
{
    use BelongsToLab, HasFactory;

    protected $table = 'diagnostic_modules_data';

    public const MODULES = [
        'otoscopy', 'tuning_fork', 'audiogram_table', 'speech_table', 'speech_graph', 'wr_comments', 'mld', 'sisi', 'quicksin',
        'aud_examiner', 'rem', 'hit', 'video_otoscopy', 'dpoae', 'abris', 'teoae',
    ];

    protected $fillable = ['lab_id', 'audiology_session_id', 'module_key', 'payload_json', 'attachment_path'];

    protected function casts(): array
    {
        return ['payload_json' => 'array'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AudiologySession::class, 'audiology_session_id');
    }
}
