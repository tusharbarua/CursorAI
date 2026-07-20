"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { Download } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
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
import { downloadAccountingCsv } from "@/lib/accounting-export";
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

interface InventoryControlReport {
  as_of: string;
  gl_balance: number;
  subledger_balance: number;
  difference: number;
  is_reconciled: boolean;
  valuation_by_item_and_warehouse: Array<{
    product_sku?: string | null;
    product_name?: string | null;
    warehouse_code?: string | null;
    quantity_on_hand: number;
    average_cost: number;
    valuation: number;
  }>;
  unposted_inventory_movements: Array<{ movement_number: string; reason: string }>;
  inventory_movements_without_journals: Array<{ movement_number: string; reason: string }>;
  negative_inventory: Array<{ product_sku?: string | null; quantity_on_hand: number }>;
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

  const { data: inventory, isLoading: inventoryLoading } = useQuery({
    queryKey: ["accounting-inventory-control", asOf],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<InventoryControlReport>>(
        "/accounting/reports/control-inventory",
        { params: { as_of: asOf } }
      );
      return data.data;
    },
    enabled: tab === "inventory",
  });

  const exportInventoryCsv = async () => {
    try {
      await downloadAccountingCsv(
        "/accounting/reports/export/inventory-control",
        { as_of: asOf },
        `inventory-control-${asOf}.csv`
      );
      toast.success("CSV downloaded");
    } catch {
      toast.error("Failed to export inventory control CSV");
    }
  };

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader title="Financial Reports" description="P&L, balance sheet, cash flow, and inventory control">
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
        {tab === "inventory" ? (
          <Button type="button" variant="outline" onClick={exportInventoryCsv}>
            <Download className="mr-2 h-4 w-4" />
            Export CSV
          </Button>
        ) : null}
      </div>

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="pnl">Profit & Loss</TabsTrigger>
          <TabsTrigger value="bs">Balance Sheet</TabsTrigger>
          <TabsTrigger value="cf">Cash Flow</TabsTrigger>
          <TabsTrigger value="inventory">Inventory Control</TabsTrigger>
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

        <TabsContent value="inventory" className="space-y-4">
          {inventoryLoading || !inventory ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <>
              <div className="flex flex-wrap items-center gap-3 text-sm">
                <span>GL balance: {formatBdtLabel(inventory.gl_balance)}</span>
                <span>Subledger: {formatBdtLabel(inventory.subledger_balance)}</span>
                <span>Difference: {formatBdtLabel(inventory.difference)}</span>
                <Badge variant={inventory.is_reconciled ? "default" : "destructive"}>
                  {inventory.is_reconciled ? "Reconciled" : "Exceptions"}
                </Badge>
              </div>

              <div className="overflow-x-auto rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>SKU</TableHead>
                      <TableHead>Product</TableHead>
                      <TableHead>Warehouse</TableHead>
                      <TableHead className="text-right">Qty</TableHead>
                      <TableHead className="text-right">Avg cost</TableHead>
                      <TableHead className="text-right">Valuation</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {inventory.valuation_by_item_and_warehouse.map((row, index) => (
                      <TableRow key={`${row.product_sku}-${row.warehouse_code}-${index}`}>
                        <TableCell>{row.product_sku || "—"}</TableCell>
                        <TableCell>{row.product_name || "—"}</TableCell>
                        <TableCell>{row.warehouse_code || "—"}</TableCell>
                        <TableCell className="text-right tabular-nums">
                          {row.quantity_on_hand}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.average_cost)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                          {formatBdtLabel(row.valuation)}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>

              {(inventory.unposted_inventory_movements.length > 0 ||
                inventory.inventory_movements_without_journals.length > 0 ||
                inventory.negative_inventory.length > 0) && (
                <div className="space-y-2 rounded-lg border p-4 text-sm">
                  <p className="font-medium">Control exceptions</p>
                  <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
                    {inventory.unposted_inventory_movements.map((row) => (
                      <li key={`unposted-${row.movement_number}`}>
                        Unposted movement {row.movement_number}
                      </li>
                    ))}
                    {inventory.inventory_movements_without_journals.map((row) => (
                      <li key={`missing-${row.movement_number}`}>
                        Missing journal for {row.movement_number}
                      </li>
                    ))}
                    {inventory.negative_inventory.map((row, index) => (
                      <li key={`negative-${row.product_sku}-${index}`}>
                        Negative stock {row.product_sku} ({row.quantity_on_hand})
                      </li>
                    ))}
                  </ul>
                </div>
              )}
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
