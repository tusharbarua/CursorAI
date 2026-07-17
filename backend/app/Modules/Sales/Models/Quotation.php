<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quotation extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'quotation_number', 'customer_id', 'guest_name', 'guest_email',
        'guest_phone', 'guest_address', 'is_guest_customer', 'lead_id', 'project_id',
        'quotation_template_id', 'quotation_terms_id', 'parent_quotation_id',
        'revision_number', 'title', 'contact_person', 'project_location',
        'quotation_date', 'valid_until', 'validity_days', 'status',
        'subtotal', 'discount_amount', 'vat_rate', 'vat_amount', 'vat_type', 'vat_inclusive', 'vat_enabled',
        'total_amount', 'currency', 'capacity_kw', 'terms', 'custom_terms_html',
        'internal_notes', 'customer_notes', 'solar_summary',
        'converted_invoice_id', 'converted_project_id',
        'sent_at', 'approved_at', 'rejected_at', 'approved_by', 'verification_code', 'verification_token',
        'terms_snapshot', 'issued_pdf_path', 'issued_pdf_hash', 'issued_pdf_at', 'content_checksum',
        'verification_revoked_at', 'verification_revoked_by', 'verification_revoke_reason', 'verification_revoke_note',
        'superseded_at', 'superseded_by_token', 'created_by',
        'outcome_status', 'outcome_at', 'outcome_by', 'archived_at',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quotation_date' => 'date',
            'valid_until' => 'date',
            'validity_days' => 'integer',
            'vat_rate' => 'decimal:4',
            'vat_inclusive' => 'boolean',
            'vat_enabled' => 'boolean',
            'is_guest_customer' => 'boolean',
            'capacity_kw' => 'decimal:4',
            'solar_summary' => 'array',
            'terms_snapshot' => 'array',
            'sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'outcome_at' => 'datetime',
            'archived_at' => 'datetime',
            'issued_pdf_at' => 'datetime',
            'verification_revoked_at' => 'datetime',
            'superseded_at' => 'datetime',
        ]);
    }

    public function issuedArchives(): HasMany
    {
        return $this->hasMany(QuotationIssuedArchive::class);
    }

    public function revokedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verification_revoked_by');
    }

    public function outcomeByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outcome_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(QuotationTemplate::class, 'quotation_template_id');
    }

    public function termsSet(): BelongsTo
    {
        return $this->belongsTo(QuotationTerm::class, 'quotation_terms_id');
    }

    public function parentQuotation(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_quotation_id');
    }

    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_invoice_id');
    }

    public function convertedProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'converted_project_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('sort_order')->orderBy('line_number');
    }

    public function itemGroups(): HasMany
    {
        return $this->hasMany(QuotationItemGroup::class)->orderBy('sort_order');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuotationVersion::class)->orderByDesc('version_number');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(QuotationApproval::class)->orderByDesc('created_at');
    }

    public function costing(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(QuotationCosting::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    public function isConvertible(): bool
    {
        return in_array($this->status, ['approved', 'sent'], true);
    }
}
