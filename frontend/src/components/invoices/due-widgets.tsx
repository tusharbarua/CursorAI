"use client";

import { AlertTriangle, Clock, Wallet } from "lucide-react";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBdt } from "@/lib/format";
import type { InvoiceAgingSummary } from "@/types/invoices";

export function DueWidgets({ summary }: { summary?: InvoiceAgingSummary | null }) {
  const widgets = [
    {
      title: "Due this week",
      value: String(summary?.due_count ?? 0),
      subtitle: "invoices approaching due date",
      icon: Clock,
      accent: "text-amber-600",
    },
    {
      title: "Overdue amount",
      value: formatBdt(summary?.overdue_amount ?? 0),
      subtitle: "past due balance",
      icon: AlertTriangle,
      accent: "text-red-600",
    },
    {
      title: "Total outstanding",
      value: formatBdt(summary?.total_outstanding ?? 0),
      subtitle: `${summary?.invoice_count ?? 0} open invoices`,
      icon: Wallet,
      accent: "text-emerald-600",
    },
  ];

  return (
    <div className="grid gap-4 sm:grid-cols-3">
      {widgets.map((w) => (
        <Card key={w.title}>
          <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle className="text-sm font-medium">{w.title}</CardTitle>
            <w.icon className={`h-4 w-4 ${w.accent}`} />
          </CardHeader>
          <CardContent>
            <div className="text-2xl font-bold tabular-nums">{w.value}</div>
            <p className="text-xs text-muted-foreground">{w.subtitle}</p>
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
