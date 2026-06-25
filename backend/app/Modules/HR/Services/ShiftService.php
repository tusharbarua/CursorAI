<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Shift;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function create(int $organizationId, array $data): Shift
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $data['organization_id'] = $organizationId;

            if (! empty($data['is_default'])) {
                Shift::query()
                    ->where('organization_id', $organizationId)
                    ->update(['is_default' => false]);
            }

            return Shift::create($data);
        });
    }

    public function update(Shift $shift, array $data): Shift
    {
        return DB::transaction(function () use ($shift, $data) {
            if (! empty($data['is_default'])) {
                Shift::query()
                    ->where('organization_id', $shift->organization_id)
                    ->where('id', '!=', $shift->id)
                    ->update(['is_default' => false]);
            }

            $shift->update($data);

            return $shift->fresh();
        });
    }

    public function delete(Shift $shift): void
    {
        $shift->delete();
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Shift::query()->where('organization_id', $organizationId);

        if ($search = $filters['search'] ?? null) {
            $query->where('name', 'ilike', "%{$search}%");
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderByDesc('is_default')->orderBy('name')->paginate($perPage);
    }
}
