"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface ReportLine {
  account_id: number;
  code: string;
  name: string;
  amount: number;
}

interface ProfitAndLossReport {
  income: ReportLine[];
  expense: ReportLine[];
  total_income: number;
  total_expense: number;
  net_profit: number;
}

interface BalanceSheetReport {
  assets: ReportLine[];
  liabilities: ReportLine[];
  equity: ReportLine[];
  total_assets: number;
  total_liabilities: number;
  total_equity: number;
}

interface CashFlowAccount {
  account_id: number;
  code: string;
  name: string;
  opening: number;
  closing: number;
  net_change: number;
}

interface CashFlowReport {
  opening_cash: number;
  closing_cash: number;
  net_change: number;
  accounts?: CashFlowAccount[];
}

export default function AccountingReportsPage() {
  const now = new Date();
  const [from, setFrom] = useState(`${now.getFullYear()}-01-01`);
  const [to, setTo] = useState(now.toISOString().slice(0, 10));
  const [asOf, setAsOf] = useState(now.toISOString().slice(0, 10));
  const [tab, setTab] = useState("pnl");

  const { data: pnl, isLoading: pnlLoading } = useQuery({
    queryKey: ["accounting-pnl", from, to],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<ProfitAndLossReport>>(
        "/accounting/reports/profit-and-loss",
        { params: { from, to } }
      );
      return data.data;
    },
    enabled: tab === "pnl",
  });

  const { data: bs, isLoading: bsLoading } = useQuery({
    queryKey: ["accounting-bs", asOf],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<BalanceSheetReport>>(
        "/accounting/reports/balance-sheet",
        { params: { as_of: asOf } }
      );
      return data.data;
    },
    enabled: tab === "bs",
  });

  const { data: cf, isLoading: cfLoading } = useQuery({
    queryKey: ["accounting-cf", from, to],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<CashFlowReport>>(
        "/accounting/reports/cash-flow",
        { params: { from, to } }
      );
      return data.data;
    },
    enabled: tab === "cf",
  });

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader title="Financial Reports" description="P&L, balance sheet, and cash movement">
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <Label>From</Label>
          <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        </div>
        <div className="space-y-1">
          <Label>To</Label>
          <Input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        </div>
        <div className="space-y-1">
          <Label>As of</Label>
          <Input type="date" value={asOf} onChange={(e) => setAsOf(e.target.value)} />
        </div>
      </div>

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="pnl">Profit & Loss</TabsTrigger>
          <TabsTrigger value="bs">Balance Sheet</TabsTrigger>
          <TabsTrigger value="cf">Cash Flow</TabsTrigger>
        </TabsList>

        <TabsContent value="pnl" className="space-y-4">
          {pnlLoading || !pnl ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <>
              <ReportSection title="Income" rows={pnl.income} total={pnl.total_income} />
              <ReportSection title="Expense" rows={pnl.expense} total={pnl.total_expense} />
              <p className="text-sm font-semibold tabular-nums">
                Net profit: {formatBdtLabel(pnl.net_profit)}
              </p>
            </>
          )}
        </TabsContent>

        <TabsContent value="bs" className="space-y-4">
          {bsLoading || !bs ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <>
              <ReportSection title="Assets" rows={bs.assets} total={bs.total_assets} />
              <ReportSection title="Liabilities" rows={bs.liabilities} total={bs.total_liabilities} />
              <ReportSection title="Equity" rows={bs.equity} total={bs.total_equity} />
            </>
          )}
        </TabsContent>

        <TabsContent value="cf" className="space-y-4">
          {cfLoading || !cf ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <>
              <div className="flex flex-wrap gap-4 text-sm">
                <span>Opening: {formatBdtLabel(cf.opening_cash)}</span>
                <span>Closing: {formatBdtLabel(cf.closing_cash)}</span>
                <span className="font-semibold">Net change: {formatBdtLabel(cf.net_change)}</span>
              </div>
              <div className="overflow-x-auto rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Code</TableHead>
                      <TableHead>Account</TableHead>
                      <TableHead className="text-right">Opening</TableHead>
                      <TableHead className="text-right">Closing</TableHead>
                      <TableHead className="text-right">Change</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {(cf.accounts || []).map((row) => (
                      <TableRow key={row.account_id}>
                        <TableCell className="tabular-nums">{row.code}</TableCell>
                        <TableCell>{row.name}</TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.opening)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.closing)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.net_change)}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </>
          )}
        </TabsContent>
      </Tabs>
    </div>
  );
}

function ReportSection({
  title,
  rows,
  total,
}: {
  title: string;
  rows: ReportLine[];
  total: number;
}) {
  return (
    <div className="space-y-2">
      <h2 className="text-sm font-semibold">{title}</h2>
      <div className="overflow-x-auto rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Account</TableHead>
              <TableHead className="text-right">Amount</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(rows || []).map((row) => (
              <TableRow key={row.account_id}>
                <TableCell className="tabular-nums">{row.code}</TableCell>
                <TableCell>{row.name}</TableCell>
                <TableCell className="text-right tabular-nums">{formatBdtLabel(row.amount)}</TableCell>
              </TableRow>
            ))}
            <TableRow className="font-semibold">
              <TableCell colSpan={2} className="text-right">
                Total {title}
              </TableCell>
              <TableCell className="text-right tabular-nums">{formatBdtLabel(total)}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </div>
    </div>
  );
}
