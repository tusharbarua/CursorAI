<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Designation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DesignationService
{
    public function create(int $organizationId, array $data): Designation
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $data['organization_id'] = $organizationId;

            return Designation::create($data);
        });
    }

    public function update(Designation $designation, array $data): Designation
    {
        $designation->update($data);

        return $designation->fresh(['department']);
    }

    public function delete(Designation $designation): void
    {
        $designation->delete();
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Designation::query()
            ->where('organization_id', $organizationId)
            ->with(['department']);

        if ($search = $filters['search'] ?? null) {
            $query->where('name', 'ilike', "%{$search}%");
        }

        if (isset($filters['department_id'])) {
            $query->where('department_id', $filters['department_id']);
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderBy('name')->paginate($perPage);
    }
}
