"use client";

import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from "recharts";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig,
} from "@/components/ui/chart";
import { formatBdt } from "@/lib/format";
import type { InvoiceAgingSummary } from "@/types/invoices";

const chartConfig = {
  amount: { label: "Outstanding", color: "hsl(160, 84%, 32%)" },
} satisfies ChartConfig;

const bucketLabels: Record<string, string> = {
  current: "Current",
  "1_30": "1–30 days",
  "31_60": "31–60 days",
  "61_90": "61–90 days",
  "90_plus": "90+ days",
};

export function AgingDashboard({ summary }: { summary?: InvoiceAgingSummary | null }) {
  const buckets = summary?.buckets;
  const chartData = buckets
    ? Object.entries(buckets).map(([key, value]) => ({
        bucket: bucketLabels[key] ?? key,
        amount: value,
      }))
    : [];

  return (
    <Card>
      <CardHeader>
        <CardTitle>AR aging</CardTitle>
        <CardDescription>
          Outstanding receivables by age bucket — {formatBdt(summary?.total_outstanding ?? 0)} total
        </CardDescription>
      </CardHeader>
      <CardContent>
        <ChartContainer config={chartConfig} className="h-[220px] w-full">
          <BarChart data={chartData} margin={{ left: 12, right: 12 }}>
            <CartesianGrid strokeDasharray="3 3" vertical={false} />
            <XAxis dataKey="bucket" tickLine={false} axisLine={false} fontSize={11} />
            <YAxis
              tickLine={false}
              axisLine={false}
              tickFormatter={(v) => formatBdt(v)}
              width={80}
            />
            <ChartTooltip
              content={
                <ChartTooltipContent formatter={(value) => formatBdt(Number(value))} />
              }
            />
            <Bar dataKey="amount" fill="var(--color-amount)" radius={[4, 4, 0, 0]} />
          </BarChart>
        </ChartContainer>
      </CardContent>
    </Card>
  );
}
