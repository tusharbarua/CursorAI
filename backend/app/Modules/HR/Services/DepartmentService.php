<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Department;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DepartmentService
{
    public function generateCode(int $organizationId): string
    {
        $count = Department::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'DEPT-' . str_pad((string) $count, 3, '0', STR_PAD_LEFT);
    }

    public function create(int $organizationId, array $data): Department
    {
        return DB::transaction(function () use ($organizationId, $data) {
            if (empty($data['code'])) {
                $data['code'] = $this->generateCode($organizationId);
            }

            $data['organization_id'] = $organizationId;

            return Department::create($data);
        });
    }

    public function update(Department $department, array $data): Department
    {
        $department->update($data);

        return $department->fresh(['parent', 'head']);
    }

    public function delete(Department $department): void
    {
        $department->delete();
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Department::query()
            ->where('organization_id', $organizationId)
            ->with(['parent', 'head'])
            ->withCount('employees');

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('code', 'ilike', "%{$search}%");
            });
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $sort = $filters['sort'] ?? 'name';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $query->orderBy(ltrim($sort, '-'), $direction);

        return $query->paginate($perPage);
    }
}
