"use client";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBdt } from "@/lib/format";
import type { ProcurementDashboardStats } from "@/types/procurement";

export function ProcurementDashboard({ stats }: { stats?: ProcurementDashboardStats | null }) {
  const widgets = [
    {
      title: "Pending approval",
      value: String(stats?.pending_approval_count ?? 0),
      subtitle: "POs awaiting sign-off",
    },
    {
      title: "Overdue delivery",
      value: String(stats?.overdue_delivery_count ?? 0),
      subtitle: "past expected date",
    },
    {
      title: "Due this week",
      value: String(stats?.due_soon_count ?? 0),
      subtitle: "deliveries approaching",
    },
    {
      title: "Open PO value",
      value: formatBdt(stats?.open_po_value ?? 0),
      subtitle: "approved & in transit",
    },
  ];

  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      {widgets.map((w) => (
        <Card key={w.title}>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium">{w.title}</CardTitle>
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
