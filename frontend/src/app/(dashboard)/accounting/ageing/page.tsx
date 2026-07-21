"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { Download } from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Table,
  TableBody,
  TableCell,
  TableFooter,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import { downloadClientCsv } from "@/lib/accounting-export";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface AgeingRow {
  id: number;
  code?: string | null;
  name: string;
  current: number;
  "1_30": number;
  "31_60": number;
  "61_90": number;
  "90_plus": number;
  total: number;
}

interface AgeingReport {
  rows: AgeingRow[];
  totals: Record<string, number>;
  grand_total: number;
}

function exportAgeingCsv(rows: AgeingRow[], prefix: string, asOf: string) {
  if (!rows.length) {
    toast.error("No ageing rows to export");
    return;
  }

  downloadClientCsv(
    ["Code", "Name", "Current", "1-30", "31-60", "61-90", "90+", "Total"],
    rows.map((row) => [
      row.code ?? "",
      row.name,
      row.current,
      row["1_30"],
      row["31_60"],
      row["61_90"],
      row["90_plus"],
      row.total,
    ]),
    `${prefix}-ageing-${asOf}.csv`
  );
}

function AgeingTable({
  rows,
  totals,
  grandTotal,
  partyLabel,
  detailHref,
}: {
  rows: AgeingRow[];
  totals?: Record<string, number>;
  grandTotal: number;
  partyLabel: string;
  detailHref: (id: number) => string;
}) {
  return (
    <div className="overflow-x-auto rounded-lg border">
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead>Code</TableHead>
            <TableHead>{partyLabel}</TableHead>
            <TableHead className="text-right">Current</TableHead>
            <TableHead className="text-right">1–30</TableHead>
            <TableHead className="text-right">31–60</TableHead>
            <TableHead className="text-right">61–90</TableHead>
            <TableHead className="text-right">90+</TableHead>
            <TableHead className="text-right">Total</TableHead>
            <TableHead />
          </TableRow>
        </TableHeader>
        <TableBody>
          {rows.length === 0 ? (
            <TableRow>
              <TableCell colSpan={9} className="text-muted-foreground">
                No outstanding balances in this ageing view.
              </TableCell>
            </TableRow>
          ) : (
            rows.map((row) => (
              <TableRow key={row.id}>
                <TableCell className="tabular-nums">{row.code || "—"}</TableCell>
                <TableCell>
                  <Link
                    href={detailHref(row.id)}
                    className="text-primary underline-offset-2 hover:underline"
                  >
                    {row.name}
                  </Link>
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row.current)}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row["1_30"])}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row["31_60"])}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row["61_90"])}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdtLabel(row["90_plus"])}
                </TableCell>
                <TableCell className="text-right font-medium tabular-nums">
                  {formatBdtLabel(row.total)}
                </TableCell>
                <TableCell className="text-right">
                  <Button variant="outline" size="sm" asChild>
                    <Link href={detailHref(row.id)}>Open</Link>
                  </Button>
                </TableCell>
              </TableRow>
            ))
          )}
        </TableBody>
        {totals && (
          <TableFooter>
            <TableRow>
              <TableCell colSpan={2} className="text-right font-semibold">
                Totals
              </TableCell>
              <TableCell className="text-right font-semibold tabular-nums">
                {formatBdtLabel(totals.current ?? 0)}
              </TableCell>
              <TableCell className="text-right font-semibold tabular-nums">
                {formatBdtLabel(totals["1_30"] ?? 0)}
              </TableCell>
              <TableCell className="text-right font-semibold tabular-nums">
                {formatBdtLabel(totals["31_60"] ?? 0)}
              </TableCell>
              <TableCell className="text-right font-semibold tabular-nums">
                {formatBdtLabel(totals["61_90"] ?? 0)}
              </TableCell>
              <TableCell className="text-right font-semibold tabular-nums">
                {formatBdtLabel(totals["90_plus"] ?? 0)}
              </TableCell>
              <TableCell className="text-right font-semibold tabular-nums">
                {formatBdtLabel(grandTotal)}
              </TableCell>
              <TableCell />
            </TableRow>
          </TableFooter>
        )}
      </Table>
    </div>
  );
}

export default function AccountingAgeingPage() {
  const [tab, setTab] = useState("ar");
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");
  const [asOf, setAsOf] = useState(new Date().toISOString().slice(0, 10));

  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(search), 300);
    return () => window.clearTimeout(t);
  }, [search]);

  const { data: arData, isLoading: arLoading } = useQuery({
    queryKey: ["accounting-ar-ageing", debounced, asOf],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<AgeingReport>>(
        "/accounting/ageing/receivable",
        { params: { search: debounced || undefined, as_of: asOf } }
      );
      return data.data;
    },
    enabled: tab === "ar",
  });

  const { data: apData, isLoading: apLoading } = useQuery({
    queryKey: ["accounting-ap-ageing", debounced, asOf],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<AgeingReport>>(
        "/accounting/ageing/payable",
        { params: { search: debounced || undefined, as_of: asOf } }
      );
      return data.data;
    },
    enabled: tab === "ap",
  });

  const activeData = tab === "ar" ? arData : apData;
  const isLoading = tab === "ar" ? arLoading : apLoading;

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader title="Ageing" description="AR and AP outstanding balances by age bucket">
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <Label>As of</Label>
          <Input type="date" value={asOf} onChange={(e) => setAsOf(e.target.value)} />
        </div>
        <div className="max-w-md flex-1 space-y-1">
          <Label>{tab === "ar" ? "Customer search" : "Supplier search"}</Label>
          <SearchInput
            value={search}
            onChange={setSearch}
            placeholder={tab === "ar" ? "Search customer…" : "Search supplier…"}
          />
        </div>
        <Button
          type="button"
          variant="outline"
          onClick={() =>
            exportAgeingCsv(
              activeData?.rows ?? [],
              tab === "ar" ? "ar" : "ap",
              asOf
            )
          }
          disabled={!activeData?.rows?.length}
        >
          <Download className="mr-2 h-4 w-4" />
          Export CSV
        </Button>
      </div>

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="ar">AR Ageing</TabsTrigger>
          <TabsTrigger value="ap">AP Ageing</TabsTrigger>
        </TabsList>

        <TabsContent value="ar" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading AR ageing…</p>
          ) : (
            <AgeingTable
              rows={arData?.rows ?? []}
              totals={arData?.totals}
              grandTotal={arData?.grand_total ?? 0}
              partyLabel="Customer"
              detailHref={(id) => `/accounting/customers/${id}`}
            />
          )}
        </TabsContent>

        <TabsContent value="ap" className="space-y-4">
          {isLoading ? (
            <p className="text-sm text-muted-foreground">Loading AP ageing…</p>
          ) : (
            <AgeingTable
              rows={apData?.rows ?? []}
              totals={apData?.totals}
              grandTotal={apData?.grand_total ?? 0}
              partyLabel="Supplier"
              detailHref={(id) => `/accounting/suppliers/${id}`}
            />
          )}
        </TabsContent>
      </Tabs>
    </div>
  );
}
