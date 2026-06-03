<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class QuotationTemplateResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_default' => $this->is_default,
            'logo_path' => $this->logo_path,
            'logo_url' => $this->logo_path ? asset('storage/' . $this->logo_path) : null,
            'cover_image_url' => ! empty($this->styling['cover_image_path'])
                ? asset('storage/' . $this->styling['cover_image_path'])
                : null,
            'signature_image_url' => ! empty($this->styling['signature_image_path'])
                ? asset('storage/' . $this->styling['signature_image_path'])
                : null,
            'proposal_signature_image_url' => ! empty($this->styling['proposal_signature_image_path'])
                ? asset('storage/' . $this->styling['proposal_signature_image_path'])
                : null,
            'watermark_url' => ! empty($this->styling['watermark_path'])
                ? asset('storage/' . $this->styling['watermark_path'])
                : ($this->logo_path ? asset('storage/' . $this->logo_path) : null),
            'header_title' => $this->header_title,
            'header_text' => $this->header_text,
            'office_address' => $this->office_address,
            'phone_numbers' => $this->phone_numbers,
            'email' => $this->email,
            'website' => $this->website,
            'social_links' => $this->social_links,
            'footer_thank_you' => $this->footer_thank_you,
            'bank_details' => $this->bank_details,
            'payment_instructions' => $this->payment_instructions,
            'signature_block' => $this->signature_block,
            'seal_path' => $this->seal_path,
            'warranty_notes' => $this->warranty_notes,
            'disclaimer' => $this->disclaimer,
            'styling' => $this->styling,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
