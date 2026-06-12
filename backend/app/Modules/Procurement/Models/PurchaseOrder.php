<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'po_number', 'supplier_id', 'purchase_request_id', 'project_id',
        'rfq_id', 'supplier_quotation_id', 'warehouse_id', 'quotation_template_id',
        'parent_po_id', 'revision_number', 'order_date', 'expected_delivery_date',
        'status', 'subtotal', 'discount_amount', 'vat_rate', 'vat_amount', 'vat_type',
        'vat_inclusive', 'total_amount', 'currency', 'terms', 'payment_terms', 'internal_notes',
        'delivery_address', 'payment_terms_days', 'delivery_schedule',
        'approved_by', 'approved_at', 'sent_at', 'verification_code', 'created_by', 'deleted_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'vat_rate' => 'decimal:4',
            'vat_inclusive' => 'boolean',
            'delivery_schedule' => 'array',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
        ]);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(QuotationTemplate::class, 'quotation_template_id');
    }

    public function supplierQuotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class);
    }

    public function parentPo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_po_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('line_number');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PurchaseOrderVersion::class)->orderByDesc('version_number');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(PurchaseOrderApproval::class)->orderByDesc('created_at');
    }

    public function goodsReceivedNotes(): HasMany
    {
        return $this->hasMany(GoodsReceivedNote::class);
    }

    public function vendorBills(): HasMany
    {
        return $this->hasMany(VendorBill::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft'], true);
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, ['approved', 'sent', 'partial_received'], true);
    }
}
