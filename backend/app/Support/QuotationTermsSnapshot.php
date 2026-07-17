<?php

namespace App\Support;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationTerm;
use App\Modules\Sales\Models\QuotationTermClause;

/**
 * Copies live quotation terms into a per-quotation snapshot for PDF auditability.
 */
class QuotationTermsSnapshot
{
    /**
     * @return array{include_in_pdf: bool, intro: ?string, clauses: list<array{title: string, content: string, sort_order: int, is_enabled: bool}>}|null
     */
    public static function capture(?QuotationTerm $terms): ?array
    {
        if (! $terms) {
            return null;
        }

        $clauses = QuotationTermClause::query()
            ->where('quotation_terms_id', $terms->id)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (QuotationTermClause $clause) => [
                'title' => (string) $clause->title,
                'content' => (string) $clause->content,
                'sort_order' => (int) $clause->sort_order,
                'is_enabled' => (bool) $clause->is_enabled,
            ])
            ->values()
            ->all();

        return [
            'include_in_pdf' => (bool) ($terms->include_in_pdf ?? true),
            'intro' => $terms->intro,
            'name' => $terms->name,
            'clauses' => $clauses,
            'captured_at' => now()->toIso8601String(),
            'source_terms_id' => $terms->id,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array{include_in_pdf: bool, intro: ?string, clauses: list<array{title: string, content: string}>}
     */
    public static function forPdf(?array $snapshot, Quotation $quotation, QuotationTermsRenderer $renderer): array
    {
        if (! is_array($snapshot) || $snapshot === []) {
            return [
                'include_in_pdf' => true,
                'intro' => null,
                'clauses' => [],
            ];
        }

        $include = (bool) ($snapshot['include_in_pdf'] ?? true);
        if (! $include) {
            return [
                'include_in_pdf' => false,
                'intro' => null,
                'clauses' => [],
            ];
        }

        $clauses = collect($snapshot['clauses'] ?? [])
            ->filter(fn ($clause) => is_array($clause) && ($clause['is_enabled'] ?? true))
            ->sortBy(fn ($clause) => (int) ($clause['sort_order'] ?? 0))
            ->map(fn ($clause) => [
                'title' => (string) ($clause['title'] ?? ''),
                'content' => $renderer->render((string) ($clause['content'] ?? ''), $quotation),
            ])
            ->values()
            ->all();

        return [
            'include_in_pdf' => true,
            'intro' => $renderer->render($snapshot['intro'] ?? null, $quotation),
            'clauses' => $clauses,
        ];
    }
}
