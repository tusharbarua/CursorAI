"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useEffect, useState } from "react";
import { PageHeader } from "@/components/shared/page-header";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableFooter,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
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

export default function AccountingAgeingPage() {
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");

  useEffect(() => {
    const t = window.setTimeout(() => setDebounced(search), 300);
    return () => window.clearTimeout(t);
  }, [search]);

  const { data, isLoading } = useQuery({
    queryKey: ["accounting-ar-ageing", debounced],
    queryFn: async () => {
      const { data } = await api.get<
        ApiSuccessResponse<{
          rows: AgeingRow[];
          totals: Record<string, number>;
          grand_total: number;
        }>
      >("/accounting/ageing/receivable", {
        params: { search: debounced || undefined },
      });
      return data.data;
    },
  });

  const rows = data?.rows ?? [];
  const totals = data?.totals;

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader title="AR Ageing" description="Outstanding receivable by age bucket">
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <div className="max-w-md">
        <SearchInput value={search} onChange={setSearch} placeholder="Search customer…" />
      </div>

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading ageing…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Code</TableHead>
                <TableHead>Customer</TableHead>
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
              {rows.map((row) => (
                <TableRow key={row.id}>
                  <TableCell className="tabular-nums">{row.code || "—"}</TableCell>
                  <TableCell>{row.name}</TableCell>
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
                      <Link href={`/accounting/customers/${row.id}`}>Open</Link>
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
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
                    {formatBdtLabel(data?.grand_total ?? 0)}
                  </TableCell>
                  <TableCell />
                </TableRow>
              </TableFooter>
            )}
          </Table>
        </div>
      )}
    </div>
  );
}
