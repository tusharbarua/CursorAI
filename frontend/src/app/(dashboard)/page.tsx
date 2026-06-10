"use client";

import { useEffect } from "react";
import { useRouter } from "next/navigation";
import {
  ArrowDownRight,
  ArrowUpRight,
  Banknote,
  FolderKanban,
  Receipt,
  Sun,
  Zap,
} from "lucide-react";
import {
  Area,
  AreaChart,
  Bar,
  BarChart,
  CartesianGrid,
  Line,
  LineChart,
  XAxis,
  YAxis,
} from "recharts";
import { Badge } from "@/components/ui/badge";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig,
} from "@/components/ui/chart";
import { Skeleton } from "@/components/ui/skeleton";
import { getDefaultHomeRoute, userHasExecutiveDashboard } from "@/lib/default-home-route";
import { useAuthStore } from "@/stores/auth-store";

const revenueData = [
  { month: "Jan", revenue: 4200000, target: 4000000 },
  { month: "Feb", revenue: 5100000, target: 4500000 },
  { month: "Mar", revenue: 4800000, target: 5000000 },
  { month: "Apr", revenue: 6200000, target: 5500000 },
  { month: "May", revenue: 7100000, target: 6000000 },
  { month: "Jun", revenue: 6800000, target: 6500000 },
];

const cashFlowData = [
  { month: "Jan", inflow: 3200000, outflow: 2800000 },
  { month: "Feb", inflow: 4100000, outflow: 3500000 },
  { month: "Mar", inflow: 3900000, outflow: 4200000 },
  { month: "Apr", inflow: 5500000, outflow: 4800000 },
  { month: "May", inflow: 6200000, outflow: 5100000 },
  { month: "Jun", inflow: 5800000, outflow: 4900000 },
];

const projectProgressData = [
  { stage: "Survey", count: 12 },
  { stage: "Design", count: 8 },
  { stage: "Procurement", count: 15 },
  { stage: "Install", count: 6 },
  { stage: "Commission", count: 4 },
  { stage: "Handover", count: 9 },
];

const revenueChartConfig = {
  revenue: { label: "Revenue", color: "hsl(160, 84%, 32%)" },
  target: { label: "Target", color: "hsl(199, 89%, 48%)" },
} satisfies ChartConfig;

const cashFlowChartConfig = {
  inflow: { label: "Inflow", color: "hsl(160, 84%, 32%)" },
  outflow: { label: "Outflow", color: "hsl(12, 76%, 61%)" },
} satisfies ChartConfig;

const projectChartConfig = {
  count: { label: "Projects", color: "hsl(160, 70%, 42%)" },
} satisfies ChartConfig;

const kpis = [
  {
    title: "Active Projects",
    value: "54",
    change: "+8",
    trend: "up" as const,
    icon: FolderKanban,
    description: "EPC pipeline",
  },
  {
    title: "Revenue (MTD)",
    value: "৳ 68.2L",
    change: "+12.4%",
    trend: "up" as const,
    icon: Receipt,
    description: "vs last month",
  },
  {
    title: "Installed Capacity",
    value: "2.4 MW",
    change: "+320 kW",
    trend: "up" as const,
    icon: Zap,
    description: "this quarter",
  },
  {
    title: "Cash Position",
    value: "৳ 1.2Cr",
    change: "-4.2%",
    trend: "down" as const,
    icon: Banknote,
    description: "net available",
  },
];

function formatBdt(value: number) {
  if (value >= 10000000) return `৳ ${(value / 10000000).toFixed(1)}Cr`;
  if (value >= 100000) return `৳ ${(value / 100000).toFixed(1)}L`;
  return `৳ ${value.toLocaleString("en-BD")}`;
}

export default function DashboardPage() {
  const router = useRouter();
  const user = useAuthStore((s) => s.user);
  const showExecutiveDashboard = userHasExecutiveDashboard(user);

  useEffect(() => {
    if (!user) return;
    if (!showExecutiveDashboard) {
      router.replace(getDefaultHomeRoute(user));
    }
  }, [user, showExecutiveDashboard, router]);

  if (!user || !showExecutiveDashboard) {
    return (
      <div className="flex flex-1 flex-col gap-4 p-6">
        <Skeleton className="h-8 w-64" />
        <div className="grid gap-4 md:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <Skeleton key={i} className="h-28" />
          ))}
        </div>
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">
            Executive Dashboard
          </h1>
          <p className="text-sm text-muted-foreground">
            Solar EPC operations overview — Alektra Renewable
          </p>
        </div>
        <Badge variant="outline" className="w-fit gap-1 border-primary/30 text-primary">
          <Sun className="h-3 w-3" />
          FY 2025–26
        </Badge>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {kpis.map((kpi) => (
          <Card key={kpi.title}>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">{kpi.title}</CardTitle>
              <kpi.icon className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{kpi.value}</div>
              <p className="flex items-center gap-1 text-xs text-muted-foreground">
                {kpi.trend === "up" ? (
                  <ArrowUpRight className="h-3 w-3 text-primary" />
                ) : (
                  <ArrowDownRight className="h-3 w-3 text-destructive" />
                )}
                <span
                  className={
                    kpi.trend === "up" ? "text-primary" : "text-destructive"
                  }
                >
                  {kpi.change}
                </span>
                {kpi.description}
              </p>
            </CardContent>
          </Card>
        ))}
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Revenue vs Target</CardTitle>
            <CardDescription>Monthly performance (BDT) — placeholder</CardDescription>
          </CardHeader>
          <CardContent>
            <ChartContainer config={revenueChartConfig} className="h-[280px] w-full">
              <LineChart data={revenueData} margin={{ left: 12, right: 12 }}>
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis dataKey="month" tickLine={false} axisLine={false} />
                <YAxis
                  tickLine={false}
                  axisLine={false}
                  tickFormatter={(v) => formatBdt(v)}
                />
                <ChartTooltip
                  content={
                    <ChartTooltipContent
                      formatter={(value) => formatBdt(Number(value))}
                    />
                  }
                />
                <Line
                  type="monotone"
                  dataKey="revenue"
                  stroke="var(--color-revenue)"
                  strokeWidth={2}
                  dot={false}
                />
                <Line
                  type="monotone"
                  dataKey="target"
                  stroke="var(--color-target)"
                  strokeWidth={2}
                  strokeDasharray="4 4"
                  dot={false}
                />
              </LineChart>
            </ChartContainer>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Cash Flow</CardTitle>
            <CardDescription>Inflow vs outflow — placeholder</CardDescription>
          </CardHeader>
          <CardContent>
            <ChartContainer config={cashFlowChartConfig} className="h-[280px] w-full">
              <AreaChart data={cashFlowData} margin={{ left: 12, right: 12 }}>
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis dataKey="month" tickLine={false} axisLine={false} />
                <YAxis
                  tickLine={false}
                  axisLine={false}
                  tickFormatter={(v) => formatBdt(v)}
                />
                <ChartTooltip
                  content={
                    <ChartTooltipContent
                      formatter={(value) => formatBdt(Number(value))}
                    />
                  }
                />
                <Area
                  type="monotone"
                  dataKey="inflow"
                  fill="var(--color-inflow)"
                  fillOpacity={0.2}
                  stroke="var(--color-inflow)"
                  stackId="a"
                />
                <Area
                  type="monotone"
                  dataKey="outflow"
                  fill="var(--color-outflow)"
                  fillOpacity={0.15}
                  stroke="var(--color-outflow)"
                />
              </AreaChart>
            </ChartContainer>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle>Project Progress by Stage</CardTitle>
          <CardDescription>
            15-stage EPC lifecycle — active projects per stage (placeholder)
          </CardDescription>
        </CardHeader>
        <CardContent>
          <ChartContainer config={projectChartConfig} className="h-[240px] w-full">
            <BarChart data={projectProgressData} margin={{ left: 12, right: 12 }}>
              <CartesianGrid strokeDasharray="3 3" vertical={false} />
              <XAxis dataKey="stage" tickLine={false} axisLine={false} />
              <YAxis tickLine={false} axisLine={false} allowDecimals={false} />
              <ChartTooltip content={<ChartTooltipContent />} />
              <Bar
                dataKey="count"
                fill="var(--color-count)"
                radius={[4, 4, 0, 0]}
              />
            </BarChart>
          </ChartContainer>
        </CardContent>
      </Card>
    </div>
  );
}
