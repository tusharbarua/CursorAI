<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class QuotationResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        $customer = $this->customer;
        $linkedCustomer = $this->customer_id && $customer;

        return [
            'id' => $this->id,
            'quotation_number' => $this->quotation_number,
            'revision_number' => $this->revision_number,
            'title' => $this->title,
            'status' => $this->status,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer'),
            'guest_name' => $this->guest_name,
            'guest_email' => $this->guest_email,
            'guest_phone' => $this->guest_phone,
            'guest_address' => $this->guest_address,
            'is_guest_customer' => $this->is_guest_customer,
            'display_customer_name' => $linkedCustomer ? $customer->name : $this->guest_name,
            'display_customer_email' => $linkedCustomer ? $customer->email : $this->guest_email,
            'display_customer_phone' => $linkedCustomer ? $customer->phone : $this->guest_phone,
            'display_customer_address' => $linkedCustomer
                ? ($customer->billing_address ?: $customer->site_address)
                : $this->guest_address,
            'customer_is_deleted' => $linkedCustomer ? $customer->trashed() : false,
            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead'),
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project'),
            'quotation_template_id' => $this->quotation_template_id,
            'template' => $this->whenLoaded('template'),
            'quotation_terms_id' => $this->quotation_terms_id,
            'terms_set' => $this->whenLoaded('termsSet'),
            'parent_quotation_id' => $this->parent_quotation_id,
            'contact_person' => $linkedCustomer
                ? ($customer->contact_person ?? $this->contact_person)
                : $this->contact_person,
            'project_location' => $this->project_location,
            'quotation_date' => $this->quotation_date?->format('Y-m-d'),
            'valid_until' => $this->valid_until?->format('Y-m-d'),
            'validity_days' => $this->validity_days ?? 20,
            'subtotal' => (float) $this->subtotal,
            'discount_amount' => (float) $this->discount_amount,
            'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => (float) $this->vat_amount,
            'vat_type' => $this->vat_type,
            'vat_inclusive' => $this->vat_inclusive,
            'vat_enabled' => $this->vat_enabled ?? true,
            'total_amount' => (float) $this->total_amount,
            'currency' => $this->currency,
            'capacity_kw' => $this->capacity_kw !== null ? (float) $this->capacity_kw : null,
            'terms' => $this->terms,
            'custom_terms_html' => $this->custom_terms_html,
            'internal_notes' => $this->internal_notes,
            'customer_notes' => $this->customer_notes,
            'solar_summary' => $this->solar_summary,
            'verification_code' => $this->verification_code,
            'verification_token' => $this->verification_token,
            'issued_pdf_path' => $this->issued_pdf_path,
            'issued_pdf_hash' => $this->issued_pdf_hash,
            'issued_pdf_at' => $this->issued_pdf_at?->toIso8601String(),
            'content_checksum' => $this->content_checksum,
            'verification_revoked_at' => $this->verification_revoked_at?->toIso8601String(),
            'verification_revoked_by' => $this->verification_revoked_by,
            'verification_revoke_reason' => $this->verification_revoke_reason,
            'verification_revoke_note' => $this->verification_revoke_note,
            'verification_public_url' => $this->verification_token
                ? rtrim((string) config('quotation_verification.url_base'), '/').'/'.$this->verification_token
                : null,
            'converted_invoice_id' => $this->converted_invoice_id,
            'converted_project_id' => $this->converted_project_id,
            'converted_invoice' => $this->whenLoaded('convertedInvoice'),
            'converted_project' => $this->whenLoaded('convertedProject'),
            'outcome_status' => $this->outcome_status,
            'outcome_at' => $this->outcome_at?->toIso8601String(),
            'outcome_by' => $this->outcome_by,
            'outcome_by_user' => $this->whenLoaded('outcomeByUser'),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'approved_by' => $this->approved_by,
            'approver' => $this->whenLoaded('approver'),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'lines' => QuotationLineResource::collection($this->whenLoaded('lines')),
            'item_groups' => $this->whenLoaded('itemGroups'),
            'versions' => $this->whenLoaded('versions'),
            'approvals' => $this->whenLoaded('approvals'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
