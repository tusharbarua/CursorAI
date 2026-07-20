<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Sales\Models\Invoice;
use Illuminate\Support\Collection;

class VatRegisterService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function salesRegister(int $organizationId, array $filters = []): array
    {
        return $this->buildRegister(
            $this->salesQuery($organizationId, $filters)->get(),
            'sales'
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function purchaseRegister(int $organizationId, array $filters = []): array
    {
        return $this->buildRegister(
            $this->purchaseQuery($organizationId, $filters)->get(),
            'purchase'
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function outputVatSummary(int $organizationId, array $filters = []): array
    {
        $rows = $this->salesQuery($organizationId, $filters)->get();

        return $this->vatSummary($rows, 'output_vat');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function inputVatSummary(int $organizationId, array $filters = []): array
    {
        $rows = $this->purchaseQuery($organizationId, $filters)->get();

        return $this->vatSummary($rows, 'input_vat');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function liabilitySummary(int $organizationId, array $filters = []): array
    {
        $output = $this->outputVatSummary($organizationId, $filters);
        $input = $this->inputVatSummary($organizationId, $filters);

        return [
            'output_vat' => $output['total_vat'],
            'input_vat' => $input['total_vat'],
            'net_liability' => round($output['total_vat'] - $input['total_vat'], 4),
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function zeroRated(int $organizationId, array $filters = []): array
    {
        $filters['tax_treatment'] = 'zero_rated';

        return $this->salesRegister($organizationId, $filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exempt(int $organizationId, array $filters = []): array
    {
        $filters['tax_treatment'] = 'exempt';

        return $this->salesRegister($organizationId, $filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function outOfScope(int $organizationId, array $filters = []): array
    {
        $filters['tax_treatment'] = 'out_of_scope';

        return $this->salesRegister($organizationId, $filters);
    }

    /**
     * @param  Collection<int, Invoice|VendorBill>  $documents
     * @return array<string, mixed>
     */
    protected function buildRegister(Collection $documents, string $side): array
    {
        $rows = $documents->map(function ($doc) use ($side) {
            $isSales = $doc instanceof Invoice;

            return [
                'id' => $doc->id,
                'document_number' => $isSales ? $doc->invoice_number : $doc->bill_number,
                'document_date' => $isSales
                    ? $doc->invoice_date?->format('Y-m-d')
                    : $doc->bill_date?->format('Y-m-d'),
                'party_id' => $isSales ? $doc->customer_id : $doc->supplier_id,
                'party_name' => $isSales ? $doc->customer?->name : $doc->supplier?->name,
                'project_id' => $doc->project_id,
                'tax_treatment' => $doc->tax_treatment ?? ($doc->vat_amount > 0 ? 'standard' : 'zero_rated'),
                'subtotal' => (float) $doc->subtotal,
                'vat_amount' => (float) $doc->vat_amount,
                'total_amount' => (float) $doc->total_amount,
                'currency' => $doc->currency ?? 'BDT',
                'posted' => (bool) $doc->journal_entry_id,
                'journal_entry_id' => $doc->journal_entry_id,
                'side' => $side,
            ];
        })->values()->all();

        return [
            'rows' => $rows,
            'totals' => [
                'subtotal' => round(collect($rows)->sum('subtotal'), 4),
                'vat_amount' => round(collect($rows)->sum('vat_amount'), 4),
                'total_amount' => round(collect($rows)->sum('total_amount'), 4),
            ],
            'count' => count($rows),
        ];
    }

    /**
     * @param  Collection<int, Invoice|VendorBill>  $documents
     * @return array<string, mixed>
     */
    protected function vatSummary(Collection $documents, string $kind): array
    {
        $byTreatment = $documents->groupBy(fn ($d) => $d->tax_treatment ?? 'standard')
            ->map(fn ($group, $treatment) => [
                'tax_treatment' => $treatment,
                'document_count' => $group->count(),
                'taxable_amount' => round($group->sum(fn ($d) => (float) $d->subtotal), 4),
                'vat_amount' => round($group->sum(fn ($d) => (float) $d->vat_amount), 4),
            ])->values()->all();

        return [
            'kind' => $kind,
            'total_vat' => round($documents->sum(fn ($d) => (float) $d->vat_amount), 4),
            'by_treatment' => $byTreatment,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function salesQuery(int $organizationId, array $filters)
    {
        $query = Invoice::query()
            ->where('organization_id', $organizationId)
            ->with(['customer:id,name,code'])
            ->whereNotNull('journal_entry_id');

        $this->applyDateFilters($query, 'invoice_date', $filters);

        if ($customerId = $filters['customer_id'] ?? null) {
            $query->where('customer_id', $customerId);
        }
        if ($projectId = $filters['project_id'] ?? null) {
            $query->where('project_id', $projectId);
        }
        if ($docNo = $filters['document_number'] ?? null) {
            $query->where('invoice_number', 'ilike', '%'.$docNo.'%');
        }
        if ($posted = $filters['posted'] ?? null) {
            $posted === 'yes'
                ? $query->whereNotNull('journal_entry_id')
                : $query->whereNull('journal_entry_id');
        }
        if ($treatment = $filters['tax_treatment'] ?? null) {
            $query->where('tax_treatment', $treatment);
        }

        return $query->orderBy('invoice_date');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function purchaseQuery(int $organizationId, array $filters)
    {
        $query = VendorBill::query()
            ->where('organization_id', $organizationId)
            ->with(['supplier:id,name,code'])
            ->whereNotNull('journal_entry_id');

        $this->applyDateFilters($query, 'bill_date', $filters);

        if ($supplierId = $filters['supplier_id'] ?? null) {
            $query->where('supplier_id', $supplierId);
        }
        if ($projectId = $filters['project_id'] ?? null) {
            $query->where('project_id', $projectId);
        }
        if ($docNo = $filters['document_number'] ?? null) {
            $query->where('bill_number', 'ilike', '%'.$docNo.'%');
        }
        if ($posted = $filters['posted'] ?? null) {
            $posted === 'yes'
                ? $query->whereNotNull('journal_entry_id')
                : $query->whereNull('journal_entry_id');
        }

        return $query->orderBy('bill_date');
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyDateFilters($query, string $dateColumn, array $filters): void
    {
        if ($from = $filters['from'] ?? null) {
            $query->whereDate($dateColumn, '>=', $from);
        }
        if ($to = $filters['to'] ?? null) {
            $query->whereDate($dateColumn, '<=', $to);
        }
    }
}
