"use client";

import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBdt } from "@/lib/format";
import type { ProjectProfitability } from "@/types/projects";

function varianceLabel(status: ProjectProfitability["variance_status"]) {
  if (status === "cost_overrun") return { text: "Cost Overrun", className: "bg-red-600" };
  if (status === "cost_saving") return { text: "Cost Saving", className: "bg-emerald-600" };
  return { text: "Neutral", className: "bg-muted text-foreground" };
}

export function ProjectProfitabilityPanel({ data }: { data: ProjectProfitability }) {
  const variance = varianceLabel(data.variance_status);
  const varianceSign = data.cost_variance >= 0 ? "+" : "";

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <CardTitle className="text-base">Project profitability analysis</CardTitle>
        <Badge className={variance.className}>{variance.text}</Badge>
      </CardHeader>
      <CardContent className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 text-sm">
        <Metric label="Quotation value" value={formatBdt(data.quotation_value)} />
        <Metric label="Projected cost (quotation costing)" value={formatBdt(data.projected_cost)} />
        <Metric label="Projected profit" value={formatBdt(data.projected_profit)} />
        <Metric label="Projected profit margin" value={`${data.projected_profit_margin_percent}%`} />
        <Metric label="Actual BOM cost" value={formatBdt(data.actual_bom_cost)} highlight />
        <Metric label="Actual profit" value={formatBdt(data.actual_profit)} />
        <Metric label="Actual profit margin" value={`${data.actual_profit_margin_percent}%`} />
        <Metric
          label="Cost variance"
          value={`${varianceSign}${formatBdt(Math.abs(data.cost_variance))}`}
        />
        <Metric
          label="Variance %"
          value={`${varianceSign}${data.cost_variance_percent}%`}
        />
      </CardContent>
    </Card>
  );
}

function Metric({
  label,
  value,
  highlight,
}: {
  label: string;
  value: string;
  highlight?: boolean;
}) {
  return (
    <div className="rounded-md border p-3">
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className={`mt-1 font-semibold tabular-nums ${highlight ? "text-emerald-700" : ""}`}>
        {value}
      </div>
    </div>
  );
}
