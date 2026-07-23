<?php

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'invoice_number', 'revision_number', 'invoice_type', 'invoice_billing_type',
        'billing_milestone', 'work_order_reference', 'work_order_date', 'mushak_challan_no', 'customer_id', 'sales_order_id',
        'quotation_id', 'approved_quotation_version_id', 'approved_quotation_reference', 'approved_quotation_date',
        'approved_contract_value', 'previously_invoiced_at_creation', 'remaining_billable_at_creation',
        'parent_invoice_id', 'project_id', 'quotation_template_id',
        'invoice_date', 'due_date', 'status', 'document_status', 'payment_status', 'payment_type', 'subtotal',
        'discount_amount', 'vat_rate', 'vat_amount', 'ait_amount', 'vat_type',
        'vat_inclusive', 'vat_pricing_mode', 'tax_code_id', 'tax_treatment', 'total_amount', 'paid_amount', 'balance_amount', 'currency',
        'journal_entry_id', 'verification_code', 'posted_at', 'sent_at',
        'delivery_challan_id', 'credit_note_id', 'debit_note_id', 'notes',
        'over_invoice_override_reason', 'over_invoice_override_by', 'over_invoice_override_at',
        'vat_mode_override_reason', 'cancelled_reason', 'cancelled_by', 'cancelled_at', 'created_by',
        'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at',
        'rejection_reason', 'posted_by', 'approved_project_name',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'work_order_date' => 'date',
            'approved_quotation_date' => 'date',
            'vat_rate' => 'decimal:4',
            'vat_inclusive' => 'boolean',
            'posted_at' => 'datetime',
            'sent_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'over_invoice_override_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ]);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function parentInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_invoice_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(QuotationTemplate::class, 'quotation_template_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort_order')->orderBy('line_number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(InvoiceVersion::class)->orderByDesc('version_number');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function debitNotes(): HasMany
    {
        return $this->hasMany(DebitNote::class);
    }

    public function deliveryChallan(): BelongsTo
    {
        return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id');
    }

    public function isPosted(): bool
    {
        return $this->journal_entry_id !== null
            || $this->document_status === 'posted';
    }

    public function isEditable(): bool
    {
        if ($this->isPosted()) {
            return false;
        }

        return in_array($this->status, ['draft'], true)
            || in_array($this->document_status, ['draft', 'submitted', 'approved', null], true);
    }

    public function isZeroVat(): bool
    {
        return ($this->vat_pricing_mode === 'zero')
            || ((float) $this->vat_amount <= 0 && (float) $this->vat_rate <= 0);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['unpaid', 'posted', 'partial', 'overdue'], true)
            && (float) $this->balance_amount > 0;
    }

    public function daysOverdue(): int
    {
        if (! $this->due_date || ! $this->isOpen()) {
            return 0;
        }

        return max(0, now()->startOfDay()->diffInDays($this->due_date, false) * -1);
    }

    public function refreshStatus(): self
    {
        $paid = (float) $this->paid_amount;
        $total = (float) $this->total_amount;
        $balance = max(0, round($total - $paid, 4));

        if (in_array($this->status, ['draft', 'cancelled', 'refunded'], true)) {
            return $this;
        }

        if ($balance <= 0 && $paid > 0) {
            $status = 'paid';
        } elseif ($paid > 0 && $balance > 0) {
            $status = 'partial';
        } elseif ($this->due_date && $this->due_date->lt(now()->startOfDay()) && $balance > 0) {
            $status = 'overdue';
        } elseif ($this->journal_entry_id) {
            $status = 'unpaid';
        } else {
            $status = $this->status;
        }

        $paymentStatus = match (true) {
            $balance <= 0 && $paid > 0 => 'paid',
            $paid > 0 && $balance > 0 => 'partially_paid',
            default => 'unpaid',
        };

        $this->update([
            'paid_amount' => $paid,
            'balance_amount' => $balance,
            'status' => $status,
            'payment_status' => $paymentStatus,
        ]);

        return $this->fresh();
    }
}
