<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class SupplierResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'contact_person' => $this->contact_person,
            'email' => $this->email,
            'phone' => $this->phone,
            'tin_number' => $this->tin_number,
            'bin_number' => $this->bin_number,
            'address' => $this->address,
            'product_categories' => $this->product_categories,
            'payment_terms' => $this->payment_terms,
            'payment_terms_days' => $this->payment_terms_days,
            'bank_details' => $this->bank_details,
            'opening_balance' => (float) $this->opening_balance,
            'account_payable_id' => $this->account_payable_id,
            'account_payable' => $this->whenLoaded('accountPayable'),
            'is_vat_registered' => $this->is_vat_registered,
            'is_active' => $this->is_active,
            'status' => $this->status,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
