"use client";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBdt } from "@/lib/format";
import type { ProjectFinancialSummary } from "@/types/projects";

export function ProjectFinancialWidgets({ financials }: { financials?: ProjectFinancialSummary | null }) {
  if (!financials) return null;

  const widgets = [
    { label: "Contract value", value: formatBdt(financials.contract_value) },
    { label: "Invoiced", value: formatBdt(financials.invoiced_total) },
    { label: "Collected", value: formatBdt(financials.paid_total) },
    { label: "Outstanding", value: formatBdt(financials.outstanding) },
    { label: "Actual cost", value: formatBdt(financials.actual_cost) },
    { label: "Gross profit", value: formatBdt(financials.profit) },
    { label: "Margin", value: `${financials.margin_percent}%` },
    { label: "PO spend", value: formatBdt(financials.purchase_orders_total) },
  ];

  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {widgets.map((w) => (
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
  );
}
