<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Model;

/** A value that lost because the same thing was changed later in the other place. */
class SyncHistory extends Model
{
    use BelongsToLab;

    public const UPDATED_AT = null;

    protected $table = 'sync_history';

    protected $fillable = ['lab_id', 'type', 'sync_id', 'field', 'old_value', 'kept_value', 'old_from', 'old_changed_at', 'restored_at'];

    protected function casts(): array
    {
        return ['old_changed_at' => 'datetime', 'restored_at' => 'datetime'];
    }
}
