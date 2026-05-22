<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class WarehouseService
{
    public function generateCode(int $organizationId): string
    {
        $count = Warehouse::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'WH-' . str_pad((string) $count, 3, '0', STR_PAD_LEFT);
    }

    public function create(int $organizationId, array $data): Warehouse
    {
        return DB::transaction(function () use ($organizationId, $data) {
            if (empty($data['code'])) {
                $data['code'] = $this->generateCode($organizationId);
            }

            $data['organization_id'] = $organizationId;

            if (! empty($data['is_default'])) {
                Warehouse::query()
                    ->where('organization_id', $organizationId)
                    ->update(['is_default' => false]);
            }

            return Warehouse::create($data);
        });
    }

    public function update(Warehouse $warehouse, array $data): Warehouse
    {
        return DB::transaction(function () use ($warehouse, $data) {
            if (! empty($data['is_default'])) {
                Warehouse::query()
                    ->where('organization_id', $warehouse->organization_id)
                    ->where('id', '!=', $warehouse->id)
                    ->update(['is_default' => false]);
            }

            $warehouse->update($data);

            return $warehouse->fresh(['manager']);
        });
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Warehouse::query()
            ->where('organization_id', $organizationId)
            ->with('manager');

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('code', 'ilike', "%{$search}%");
            });
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if ($type = $filters['type'] ?? null) {
            $query->where('type', $type);
        }

        return $query->orderBy('code')->paginate($perPage);
    }
}
