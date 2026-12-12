<?php

namespace App\Http\Resources;

use App\Support\DailyConveyanceAuthorization;
use App\Support\FinancialDataPolicy;
use App\Support\QuotationCostingAuthorization;
use Illuminate\Http\Request;

class UserResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        $linked = null;
        if ($this->relationLoaded('employee') && $this->employee) {
            $linked = [
                'id' => $this->employee->id,
                'employee_code' => $this->employee->employee_code,
                'full_name' => $this->employee->full_name,
                'is_active' => $this->employee->is_active,
            ];
        }

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'employee_code' => $this->employee_code,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'designation' => $this->designation,
            'department' => $this->department,
            'is_active' => $this->is_active,
            'has_financial_access' => $this->has_financial_access,
            'is_system_account' => (bool) $this->is_system_account,
            'must_change_password' => (bool) $this->must_change_password,
            'password_set_at' => $this->password_set_at?->toIso8601String(),
            'system_account_reason' => $this->system_account_reason,
            'linked_employee' => $linked,
            'can_view_product_cost' => FinancialDataPolicy::canViewProductCost($this->resource),
            'can_manage_products' => FinancialDataPolicy::canManageProducts($this->resource),
            'can_view_quotation_costing' => QuotationCostingAuthorization::canView($this->resource),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values()->all()),
            'permissions' => $this->whenLoaded('permissions', function () {
                $names = $this->getAllPermissions()->pluck('name');
                if (DailyConveyanceAuthorization::isEligibleEmployeeSelfService($this->resource)) {
                    $names = $names->merge(DailyConveyanceAuthorization::SELF_SERVICE_PERMISSIONS)->unique()->values();
                }

                return $names;
            }),
            'organization' => $this->whenLoaded('organization'),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
