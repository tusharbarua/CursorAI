"use client";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBdt } from "@/lib/format";
import type { ProjectDashboard } from "@/types/projects";

export function ProjectDashboardWidgets({ data }: { data?: ProjectDashboard | null }) {
  const s = data?.summary;
  const widgets = [
    { title: "Active projects", value: String(s?.active_projects ?? 0), sub: `${s?.total_projects ?? 0} total` },
    { title: "Overdue", value: String(s?.overdue_projects ?? 0), sub: "past target date" },
    { title: "Pipeline value", value: formatBdt(s?.total_contract_value ?? 0), sub: "contract value" },
    { title: "Net metering alerts", value: String(s?.net_metering_reminders_due ?? 0), sub: "reminders due" },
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
            <p className="text-xs text-muted-foreground">{w.sub}</p>
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
