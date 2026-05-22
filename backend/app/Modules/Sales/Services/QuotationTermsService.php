<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\QuotationTerm;
use App\Modules\Sales\Models\QuotationTermClause;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class QuotationTermsService
{
    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = QuotationTerm::query()
            ->where('organization_id', $organizationId)
            ->withCount('clauses');

        if ($category = $filters['category'] ?? null) {
            $query->where('category', $category);
        }

        if ($search = $filters['search'] ?? null) {
            $query->where('name', 'ilike', "%{$search}%");
        }

        return $query->orderByDesc('is_default')->orderBy('name')->paginate($perPage);
    }

    public function getDefault(int $organizationId, string $category = 'solar_epc'): ?QuotationTerm
    {
        return QuotationTerm::query()
            ->where('organization_id', $organizationId)
            ->where('category', $category)
            ->where('is_active', true)
            ->where('is_default', true)
            ->with('clauses')
            ->first();
    }

    public function create(int $organizationId, array $data): QuotationTerm
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $clauses = $data['clauses'] ?? [];
            unset($data['clauses']);

            $data['organization_id'] = $organizationId;

            if (! empty($data['is_default'])) {
                $this->clearDefault($organizationId, $data['category'] ?? 'solar_epc');
            }

            $terms = QuotationTerm::create($data);

            if ($clauses) {
                $this->syncClauses($terms, $clauses);
            }

            return $terms->load('clauses');
        });
    }

    public function update(QuotationTerm $terms, array $data): QuotationTerm
    {
        return DB::transaction(function () use ($terms, $data) {
            $clauses = $data['clauses'] ?? null;
            unset($data['clauses']);

            if (! empty($data['is_default'])) {
                $this->clearDefault($terms->organization_id, $terms->category, $terms->id);
            }

            $terms->update($data);

            if ($clauses !== null) {
                $this->syncClauses($terms, $clauses);
            }

            return $terms->fresh('clauses');
        });
    }

    public function delete(QuotationTerm $terms): void
    {
        if ($terms->is_default) {
            throw new \InvalidArgumentException('Cannot delete the default terms set.');
        }

        $terms->clauses()->delete();
        $terms->delete();
    }

    public function syncClauses(QuotationTerm $terms, array $clauses): QuotationTerm
    {
        $terms->clauses()->delete();

        foreach ($clauses as $index => $clause) {
            QuotationTermClause::create([
                'organization_id' => $terms->organization_id,
                'quotation_terms_id' => $terms->id,
                'title' => $clause['title'],
                'content' => $clause['content'],
                'sort_order' => $clause['sort_order'] ?? $index,
                'is_enabled' => $clause['is_enabled'] ?? true,
            ]);
        }

        return $terms->fresh('clauses');
    }

    public function reorderClauses(QuotationTerm $terms, array $orderedIds): QuotationTerm
    {
        foreach ($orderedIds as $index => $clauseId) {
            QuotationTermClause::query()
                ->where('quotation_terms_id', $terms->id)
                ->where('id', $clauseId)
                ->update(['sort_order' => $index]);
        }

        return $terms->fresh('clauses');
    }

    protected function clearDefault(int $organizationId, string $category, ?int $exceptId = null): void
    {
        QuotationTerm::query()
            ->where('organization_id', $organizationId)
            ->where('category', $category)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->update(['is_default' => false]);
    }
}
