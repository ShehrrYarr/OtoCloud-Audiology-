<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class LabScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $labId = app(TenantContext::class)->id();

        if ($labId !== null) {
            $builder->where($model->qualifyColumn('lab_id'), $labId);
        }
    }
}
