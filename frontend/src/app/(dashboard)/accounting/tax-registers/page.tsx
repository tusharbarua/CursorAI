"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { Download } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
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
import { downloadAccountingCsv } from "@/lib/accounting-export";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface VatRegisterRow {
  id: number;
  document_number: string;
  document_date?: string | null;
  party_name?: string | null;
  tax_treatment?: string | null;
  subtotal: number;
  vat_amount: number;
  total_amount: number;
  posted: boolean;
}

interface VatRegisterReport {
  rows: VatRegisterRow[];
  totals: {
    subtotal: number;
    vat_amount: number;
    total_amount: number;
  };
  count: number;
}

interface VatSummaryReport {
  kind: string;
  total_vat: number;
  by_treatment: Array<{
    tax_treatment: string;
    document_count: number;
    taxable_amount: number;
    vat_amount: number;
  }>;
}

interface VatLiabilityReport {
  output_vat: number;
  input_vat: number;
  net_liability: number;
  from?: string | null;
  to?: string | null;
}

const TAB_CONFIG = {
  sales: { endpoint: "/accounting/reports/vat-sales", exportPath: "/accounting/reports/export/vat-sales" },
  purchases: {
    endpoint: "/accounting/reports/vat-purchases",
    exportPath: "/accounting/reports/export/vat-purchases",
  },
  output: { endpoint: "/accounting/reports/vat-output-summary" },
  input: { endpoint: "/accounting/reports/vat-input-summary" },
  liability: { endpoint: "/accounting/reports/vat-liability-summary" },
  zero: { endpoint: "/accounting/reports/vat-zero-rated" },
  exempt: { endpoint: "/accounting/reports/vat-exempt" },
  "out-of-scope": { endpoint: "/accounting/reports/vat-out-of-scope" },
} as const;

type TabKey = keyof typeof TAB_CONFIG;

function RegisterTable({ report }: { report?: VatRegisterReport }) {
  const rows = report?.rows ?? [];

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap gap-4 text-sm">
        <span>Documents: {report?.count ?? 0}</span>
        <span>Subtotal: {formatBdtLabel(report?.totals.subtotal ?? 0)}</span>
        <span>VAT: {formatBdtLabel(report?.totals.vat_amount ?? 0)}</span>
        <span className="font-semibold">
          Total: {formatBdtLabel(report?.totals.total_amount ?? 0)}
        </span>
      </div>
      <div className="overflow-x-auto rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Document</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Party</TableHead>
              <TableHead>Treatment</TableHead>
              <TableHead className="text-right">Subtotal</TableHead>
              <TableHead className="text-right">VAT</TableHead>
              <TableHead className="text-right">Total</TableHead>
              <TableHead>Posted</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 ? (
              <TableRow>
                <TableCell colSpan={8} className="text-muted-foreground">
                  No VAT documents in this period.
                </TableCell>
              </TableRow>
            ) : (
              rows.map((row) => (
                <TableRow key={row.id}>
                  <TableCell>{row.document_number}</TableCell>
                  <TableCell>{row.document_date || "—"}</TableCell>
                  <TableCell>{row.party_name || "—"}</TableCell>
                  <TableCell>{row.tax_treatment || "—"}</TableCell>
                  <TableCell className="text-right tabular-nums">
                    {formatBdtLabel(row.subtotal)}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {formatBdtLabel(row.vat_amount)}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {formatBdtLabel(row.total_amount)}
                  </TableCell>
                  <TableCell>{row.posted ? "Yes" : "No"}</TableCell>
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>
    </div>
  );
}

function SummaryTable({ report }: { report?: VatSummaryReport }) {
  return (
    <div className="space-y-3">
      <p className="text-sm font-semibold tabular-nums">
        Total VAT: {formatBdtLabel(report?.total_vat ?? 0)}
      </p>
      <div className="overflow-x-auto rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Treatment</TableHead>
              <TableHead className="text-right">Documents</TableHead>
              <TableHead className="text-right">Taxable amount</TableHead>
              <TableHead className="text-right">VAT</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(report?.by_treatment ?? []).map((row) => (
              <TableRow key={row.tax_treatment}>
                <TableCell>{row.tax_treatment}</TableCell>
                <TableCell className="text-right tabular-nums">{row.document_count}</TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row.taxable_amount)}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row.vat_amount)}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  );
}

export default function TaxRegistersPage() {
  const now = new Date();
  const [from, setFrom] = useState(`${now.getFullYear()}-01-01`);
  const [to, setTo] = useState(now.toISOString().slice(0, 10));
  const [tab, setTab] = useState<TabKey>("sales");

  const params = { from, to };
  const config = TAB_CONFIG[tab];

  const { data, isLoading } = useQuery({
    queryKey: ["accounting-vat-register", tab, from, to],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<unknown>>(config.endpoint, { params });
      return data.data;
    },
  });

  const exportCsv = async () => {
    const exportPath = "exportPath" in config ? config.exportPath : undefined;
    if (!exportPath) {
      toast.error("CSV export is not available for this register");
      return;
    }

    try {
      await downloadAccountingCsv(exportPath, params, `vat-${tab}-${from}-to-${to}.csv`);
      toast.success("CSV downloaded");
    } catch {
      toast.error("Failed to export CSV");
    }
  };

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader title="Tax Registers" description="VAT sales, purchases, and liability summaries (BDT)">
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
        {"exportPath" in config ? (
          <Button type="button" variant="outline" onClick={exportCsv}>
            <Download className="mr-2 h-4 w-4" />
            Export CSV
          </Button>
        ) : null}
      </div>

      <Tabs value={tab} onValueChange={(value) => setTab(value as TabKey)}>
        <TabsList className="flex h-auto flex-wrap">
          <TabsTrigger value="sales">VAT sales</TabsTrigger>
          <TabsTrigger value="purchases">VAT purchases</TabsTrigger>
          <TabsTrigger value="output">Output summary</TabsTrigger>
          <TabsTrigger value="input">Input summary</TabsTrigger>
          <TabsTrigger value="liability">Liability</TabsTrigger>
          <TabsTrigger value="zero">Zero-rated</TabsTrigger>
          <TabsTrigger value="exempt">Exempt</TabsTrigger>
          <TabsTrigger value="out-of-scope">Out of scope</TabsTrigger>
        </TabsList>

        <TabsContent value="sales" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <RegisterTable report={data as VatRegisterReport} />
          )}
        </TabsContent>
        <TabsContent value="purchases" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <RegisterTable report={data as VatRegisterReport} />
          )}
        </TabsContent>
        <TabsContent value="output" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <SummaryTable report={data as VatSummaryReport} />
          )}
        </TabsContent>
        <TabsContent value="input" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <SummaryTable report={data as VatSummaryReport} />
          )}
        </TabsContent>
        <TabsContent value="liability" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <div className="grid gap-3 sm:grid-cols-3">
              <div className="rounded-lg border p-4">
                <p className="text-xs text-muted-foreground">Output VAT</p>
                <p className="text-lg font-semibold tabular-nums">
                  {formatBdtLabel((data as VatLiabilityReport)?.output_vat ?? 0)}
                </p>
              </div>
              <div className="rounded-lg border p-4">
                <p className="text-xs text-muted-foreground">Input VAT</p>
                <p className="text-lg font-semibold tabular-nums">
                  {formatBdtLabel((data as VatLiabilityReport)?.input_vat ?? 0)}
                </p>
              </div>
              <div className="rounded-lg border p-4">
                <p className="text-xs text-muted-foreground">Net liability</p>
                <p className="text-lg font-semibold tabular-nums">
                  {formatBdtLabel((data as VatLiabilityReport)?.net_liability ?? 0)}
                </p>
              </div>
            </div>
          )}
        </TabsContent>
        <TabsContent value="zero" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <RegisterTable report={data as VatRegisterReport} />
          )}
        </TabsContent>
        <TabsContent value="exempt" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <RegisterTable report={data as VatRegisterReport} />
          )}
        </TabsContent>
        <TabsContent value="out-of-scope" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading…</p>
          ) : (
            <RegisterTable report={data as VatRegisterReport} />
          )}
        </TabsContent>
      </Tabs>
    </div>
  );
}
