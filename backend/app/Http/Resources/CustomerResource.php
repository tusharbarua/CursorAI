<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class CustomerResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'contact_person' => $this->contact_person,
            'customer_type' => $this->customer_type,
            'email' => $this->email,
            'phone' => $this->phone,
            'alternate_phone' => $this->alternate_phone,
            'tin_number' => $this->tin_number,
            'bin_number' => $this->bin_number,
            'nid_number' => $this->nid_number,
            'trade_license' => $this->trade_license,
            'billing_address' => $this->billing_address,
            'shipping_address' => $this->shipping_address,
            'site_address' => $this->site_address,
            'district' => $this->district,
            'upazila' => $this->upazila,
            'lead_source' => $this->lead_source,
            'assigned_sales_engineer_id' => $this->assigned_sales_engineer_id,
            'assigned_sales_engineer' => $this->whenLoaded('assignedSalesEngineer'),
            'credit_limit' => (float) $this->credit_limit,
            'opening_balance' => (float) $this->opening_balance,
            'payment_terms_days' => $this->payment_terms_days,
            'account_receivable_id' => $this->account_receivable_id,
            'account_receivable' => $this->whenLoaded('accountReceivable'),
            'is_vat_registered' => $this->is_vat_registered,
            'is_active' => $this->is_active,
            'status' => $this->status,
            'metadata' => $this->metadata,
            'notes' => $this->notes,
            'invoices' => $this->whenLoaded('invoices'),
            'quotations_count' => $this->whenCounted('quotations'),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
