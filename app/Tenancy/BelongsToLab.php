<?php

namespace App\Tenancy;

use App\Models\Lab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes every query to the current lab and stamps lab_id on create.
 * Writing a row for another lab while a lab context is active is refused.
 */
trait BelongsToLab
{
    public static function bootBelongsToLab(): void
    {
        static::addGlobalScope(new LabScope);

        static::creating(function (Model $model) {
            $current = app(TenantContext::class)->id();

            if ($model->lab_id === null) {
                $model->lab_id = $current;
            }

            static::guardLab($model, $current);
        });

        static::updating(function (Model $model) {
            static::guardLab($model, app(TenantContext::class)->id());
        });
    }

    protected static function guardLab(Model $model, ?int $current): void
    {
        if ($model->lab_id === null) {
            throw new TenantViolation('A lab-owned record must have a lab_id.');
        }

        if ($current !== null && (int) $model->lab_id !== $current) {
            throw new TenantViolation('Cannot write a record that belongs to another lab.');
        }
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }
}
