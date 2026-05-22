<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeliveryChallan extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'challan_number', 'customer_id', 'sales_order_id',
        'project_id', 'invoice_id', 'quotation_id', 'challan_date', 'status',
        'vehicle_no', 'driver_name', 'received_by_name', 'delivery_address',
        'notes', 'dispatched_by', 'delivered_at', 'signature_notes',
    ];

    protected function casts(): array
    {
        return [
            'challan_date' => 'date',
            'delivered_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryChallanLine::class)->orderBy('line_number');
    }
}
