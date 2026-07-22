"use client";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBdt } from "@/lib/format";
import type { ProjectFinancialSummary } from "@/types/projects";

export function ProjectFinancialWidgets({ financials }: { financials?: ProjectFinancialSummary | null }) {
  if (!financials) return null;

  const commercial = [
    { label: "Approved / sold contract", value: formatBdt(financials.commercial?.sold_contract_value ?? financials.contract_value) },
    { label: "Previously invoiced (posted)", value: formatBdt(financials.commercial?.previously_invoiced ?? financials.invoiced_total) },
    { label: "Draft invoices", value: formatBdt(financials.commercial?.current_draft_invoices ?? financials.draft_invoiced_total ?? 0) },
    { label: "Unbilled contract value", value: formatBdt(financials.commercial?.unbilled_contract_value ?? financials.unbilled_contract_value ?? 0) },
  ];

  const accounting = [
    { label: "Accounts Receivable", value: formatBdt(financials.accounting?.accounts_receivable ?? financials.outstanding) },
    { label: "Amount received", value: formatBdt(financials.accounting?.amount_received ?? financials.paid_total) },
    { label: "Overdue", value: formatBdt(financials.accounting?.overdue_amount ?? 0) },
    { label: "Actual cost", value: formatBdt(financials.actual_cost) },
  ];

  return (
    <div className="space-y-4">
      <div>
        <h3 className="mb-2 text-sm font-semibold">Commercial summary</h3>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {commercial.map((w) => (
            <Card key={w.label}>
              <CardHeader className="pb-1">
                <CardTitle className="text-xs font-medium text-muted-foreground">{w.label}</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-lg font-semibold tabular-nums">{w.value}</div>
              </CardContent>
            </Card>
          ))}
        </div>
        <p className="mt-2 text-xs text-muted-foreground">
          Contract value is commercial backlog. It is not Accounts Receivable until an invoice is posted.
        </p>
      </div>
      <div>
        <h3 className="mb-2 text-sm font-semibold">Accounting summary</h3>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {accounting.map((w) => (
            <Card key={w.label}>
              <CardHeader className="pb-1">
                <CardTitle className="text-xs font-medium text-muted-foreground">{w.label}</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-lg font-semibold tabular-nums">{w.value}</div>
              </CardContent>
            </Card>
          ))}
        </div>
      </div>
    </div>
  );
}
