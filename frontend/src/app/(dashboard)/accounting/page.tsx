"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { PageHeader } from "@/components/shared/page-header";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { accountingSubModules } from "@/lib/accounting-navigation";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

export default function AccountingPage() {
  const { data: dashboard } = useQuery({
    queryKey: ["accounting-dashboard"],
    queryFn: async () => {
      const { data } = await api.get<
        ApiSuccessResponse<{
          accounts_receivable: number;
          overdue_receivable: number;
          customer_advances: number;
          financial_year: number;
          open_period: string;
        }>
      >("/accounting/dashboard");
      return data.data;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader
        title="Accounting"
        description="Operational double-entry ledger — BDT, configurable VAT"
      />

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Accounts Receivable</CardDescription>
            <CardTitle className="text-xl tabular-nums">
              {formatBdtLabel(dashboard?.accounts_receivable ?? 0)}
            </CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Overdue Receivable</CardDescription>
            <CardTitle className="text-xl tabular-nums">
              {formatBdtLabel(dashboard?.overdue_receivable ?? 0)}
            </CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Customer Advances</CardDescription>
            <CardTitle className="text-xl tabular-nums">
              {formatBdtLabel(dashboard?.customer_advances ?? 0)}
            </CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Open Period</CardDescription>
            <CardTitle className="text-xl">{dashboard?.open_period ?? "—"}</CardTitle>
          </CardHeader>
        </Card>
      </div>

      <div className="grid gap-4 md:grid-cols-3">
        {accountingSubModules.map((m) => (
          <Link key={m.href + m.title} href={m.href}>
            <Card className="h-full transition-colors hover:border-primary/40 hover:bg-muted/30">
              <CardHeader>
                <m.icon className="mb-2 h-7 w-7 text-foreground" />
                <CardTitle className="text-base">{m.title}</CardTitle>
                <CardDescription>{m.description}</CardDescription>
              </CardHeader>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  );
}
