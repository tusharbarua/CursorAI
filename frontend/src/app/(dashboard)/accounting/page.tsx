"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { PageHeader } from "@/components/shared/page-header";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { resolveDashboardCardHref } from "@/lib/accounting-dashboard-links";
import { accountingSubModules } from "@/lib/accounting-navigation";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface DashboardCard {
  key: string;
  label: string;
  amount?: number;
  count?: number;
  value?: string | number;
  href?: string | null;
}

interface WorkQueueItem {
  key: string;
  label: string;
  count: number;
  amount?: number;
  href?: string | null;
}

interface AccountingDashboard {
  accounts_receivable?: number;
  overdue_receivable?: number;
  customer_advances?: number;
  financial_year?: string | number;
  open_period?: string;
  cards?: DashboardCard[];
  work_queue?: WorkQueueItem[];
}

function cardPrimary(card: DashboardCard): string {
  if (typeof card.amount === "number") return formatBdtLabel(card.amount);
  if (typeof card.count === "number") return String(card.count);
  if (card.value !== undefined && card.value !== null) return String(card.value);
  return "—";
}

export default function AccountingPage() {
  const { data: dashboard, isLoading } = useQuery({
    queryKey: ["accounting-dashboard"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<AccountingDashboard>>(
        "/accounting/dashboard"
      );
      return data.data;
    },
  });

  const cards = dashboard?.cards?.length
    ? dashboard.cards
    : [
        {
          key: "ar_total",
          label: "Accounts Receivable",
          amount: dashboard?.accounts_receivable ?? 0,
          href: "/accounting/customers?filter=open_active",
        },
        {
          key: "ar_overdue",
          label: "Overdue Receivables",
          amount: dashboard?.overdue_receivable ?? 0,
          href: "/accounting/ageing?focus=overdue",
        },
        {
          key: "customer_advances",
          label: "Customer Advances",
          amount: dashboard?.customer_advances ?? 0,
          href: "/accounting/advances",
        },
        {
          key: "open_period",
          label: "Open Period",
          value: dashboard?.open_period ?? "—",
          href: "/accounting/settings/financial-years",
        },
      ];

  const workQueue = dashboard?.work_queue ?? [];

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader
        title="Accounting"
        description="Operational double-entry ledger — BDT, configurable VAT"
      />

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading dashboard…</p>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          {cards.map((card) => {
            const href = resolveDashboardCardHref(card);
            const body = (
              <Card
                className={
                  href
                    ? "h-full transition-colors hover:border-primary/40 hover:bg-muted/30"
                    : "h-full opacity-70"
                }
              >
                <CardHeader className="pb-2">
                  <CardDescription>{card.label}</CardDescription>
                  <CardTitle className="text-xl tabular-nums">{cardPrimary(card)}</CardTitle>
                  {!href && (
                    <p className="pt-1 text-xs text-muted-foreground">Not yet available</p>
                  )}
                </CardHeader>
              </Card>
            );

            if (!href) {
              return (
                <div key={card.key} aria-disabled className="cursor-not-allowed">
                  {body}
                </div>
              );
            }

            return (
              <Link key={card.key} href={href} className="block">
                {body}
              </Link>
            );
          })}
        </div>
      )}

      {workQueue.length > 0 && (
        <div className="space-y-3">
          <h2 className="text-sm font-semibold tracking-tight">Work queue</h2>
          <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b bg-muted/40 text-left text-muted-foreground">
                  <th className="px-3 py-2 font-medium">Item</th>
                  <th className="px-3 py-2 text-right font-medium">Count</th>
                  <th className="px-3 py-2 text-right font-medium">Amount</th>
                  <th className="px-3 py-2 text-right font-medium">Action</th>
                </tr>
              </thead>
              <tbody>
                {workQueue.map((item) => {
                  const href = resolveDashboardCardHref(item);
                  return (
                  <tr key={item.key} className="border-b last:border-0">
                    <td className="px-3 py-2">{item.label}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{item.count}</td>
                    <td className="px-3 py-2 text-right tabular-nums">
                      {typeof item.amount === "number" ? formatBdtLabel(item.amount) : "—"}
                    </td>
                    <td className="px-3 py-2 text-right">
                      {href ? (
                        <Link
                          href={href}
                          className="text-emerald-700 underline-offset-2 hover:underline"
                        >
                          Open
                        </Link>
                      ) : (
                        <span className="text-xs text-muted-foreground">Not yet available</span>
                      )}
                    </td>
                  </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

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
