<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory;

    /** Mirrors the column defaults so new instances are complete before a refresh. */
    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'slug', 'description', 'max_patients', 'max_storage_mb', 'is_active'];

    protected function casts(): array
    {
        return [
            'max_patients' => 'integer',
            'max_storage_mb' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function labs(): HasMany
    {
        return $this->hasMany(Lab::class);
    }
}
