"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { PageHeader } from "@/components/shared/page-header";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import api from "@/lib/api";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { HrDashboardStats } from "@/types/hr";

export default function HrDashboardPage() {
  const { data: stats, isLoading } = useQuery({
    queryKey: ["hr-dashboard"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<HrDashboardStats>>("/hr/dashboard");
      return res.data;
    },
  });

  const statCards = [
    { label: "Total employees", value: stats?.total_employees },
    { label: "Active employees", value: stats?.active_employees },
    { label: "Present today", value: stats?.present_today },
    { label: "Late today", value: stats?.late_today },
    { label: "Absent today", value: stats?.absent_today },
    { label: "On leave today", value: stats?.on_leave_today },
    { label: "Pending leave requests", value: stats?.pending_leave_requests },
    {
      label: "Current month payroll cost",
      value: stats ? formatBdt(stats.current_month_payroll_cost) : undefined,
    },
    { label: "Upcoming contract expiry", value: stats?.upcoming_contract_expiry },
  ];

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="HR Dashboard"
        description="Workforce overview, attendance snapshot, and payroll summary"
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {statCards.map((card) => (
          <Card key={card.label}>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                {card.label}
              </CardTitle>
            </CardHeader>
            <CardContent>
              {isLoading ? (
                <Skeleton className="h-8 w-24" />
              ) : (
                <p className="text-2xl font-semibold tabular-nums">{card.value ?? "—"}</p>
              )}
            </CardContent>
          </Card>
        ))}
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Recent joinings</CardTitle>
          </CardHeader>
          <CardContent>
            {isLoading && <p className="text-sm text-muted-foreground">Loading…</p>}
            {!isLoading && !stats?.recent_joinings?.length && (
              <p className="text-sm text-muted-foreground">No recent joinings</p>
            )}
            <ul className="space-y-2">
              {stats?.recent_joinings?.map((j) => (
                <li key={j.id} className="flex items-center justify-between text-sm">
                  <Link
                    href={`/hr/employees/${j.id}`}
                    className="font-medium text-emerald-700 hover:underline dark:text-emerald-400"
                  >
                    {j.name}
                  </Link>
                  <span className="text-muted-foreground">{formatDate(j.join_date)}</span>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">Recent activity</CardTitle>
          </CardHeader>
          <CardContent>
            {isLoading && <p className="text-sm text-muted-foreground">Loading…</p>}
            {!isLoading && !stats?.recent_activities?.length && (
              <p className="text-sm text-muted-foreground">No recent activity</p>
            )}
            <ul className="space-y-2">
              {stats?.recent_activities?.map((a, i) => (
                <li key={i} className="text-sm">
                  <p>{a.description}</p>
                  <p className="text-xs text-muted-foreground">{formatDate(a.created_at)}</p>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
