<?php

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'code', 'name', 'contact_person', 'customer_type', 'email', 'phone',
        'alternate_phone', 'tin_number', 'bin_number', 'nid_number', 'trade_license',
        'billing_address', 'shipping_address', 'site_address', 'district', 'upazila',
        'lead_source', 'assigned_sales_engineer_id', 'credit_limit', 'opening_balance',
        'payment_terms_days', 'account_receivable_id', 'is_vat_registered', 'is_active',
        'status', 'metadata', 'notes',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'credit_limit' => 'decimal:4',
            'opening_balance' => 'decimal:4',
            'is_vat_registered' => 'boolean',
            'is_active' => 'boolean',
            'metadata' => 'array',
        ]);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $field ??= $this->getRouteKeyName();

        return static::query()
            ->withTrashed()
            ->where($field, $value)
            ->when(
                app()->bound('current_organization_id'),
                fn ($query) => $query->where('organization_id', app('current_organization_id'))
            )
            ->first();
    }

    public function assignedSalesEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_sales_engineer_id');
    }

    public function accountReceivable(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_receivable_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }
}
