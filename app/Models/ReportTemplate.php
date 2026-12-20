<?php

namespace App\Models;

use App\Tenancy\BelongsToLab;
use Illuminate\Database\Eloquent\Model;

/** A report layout designed by a lab in the drag-and-drop designer. */
class ReportTemplate extends Model
{
    use BelongsToLab;

    protected $attributes = ['is_favourite' => false];

    protected $fillable = ['lab_id', 'name', 'description', 'layout_json', 'is_favourite'];

    protected function casts(): array
    {
        return ['layout_json' => 'array', 'is_favourite' => 'boolean'];
    }
}
