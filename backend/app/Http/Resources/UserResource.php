<?php

namespace App\Http\Resources;

use App\Support\FinancialDataPolicy;
use App\Support\QuotationCostingAuthorization;
use Illuminate\Http\Request;

class UserResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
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
            'can_view_product_cost' => FinancialDataPolicy::canViewProductCost($this->resource),
            'can_manage_products' => FinancialDataPolicy::canManageProducts($this->resource),
            'can_view_quotation_costing' => QuotationCostingAuthorization::canView($this->resource),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values()->all()),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->getAllPermissions()->pluck('name')),
            'organization' => $this->whenLoaded('organization'),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
