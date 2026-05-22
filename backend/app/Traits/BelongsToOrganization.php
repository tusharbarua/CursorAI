<?php

namespace App\Traits;

use App\Modules\Core\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::creating(function ($model): void {
            if (empty($model->organization_id) && app()->bound('current_organization_id')) {
                $model->organization_id = app('current_organization_id');
            }
        });

        static::addGlobalScope('organization', function (Builder $builder): void {
            if (! app()->bound('current_organization_id')) {
                return;
            }

            $organizationId = (int) app('current_organization_id');

            if ($organizationId <= 0) {
                return;
            }

            $builder->where(
                $builder->getModel()->getTable().'.organization_id',
                $organizationId
            );
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
