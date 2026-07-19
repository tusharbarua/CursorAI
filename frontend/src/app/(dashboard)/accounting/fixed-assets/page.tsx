"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface FixedAssetRow {
  id: number;
  asset_code: string;
  name: string;
  category?: string | null;
  acquisition_cost: number;
  accumulated_depreciation: number;
  book_value: number;
  status: string;
  currency: string;
}

export default function FixedAssetsPage() {
  const { data = [], isLoading } = useQuery({
    queryKey: ["accounting-fixed-assets"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<FixedAssetRow[]>>("/accounting/fixed-assets");
      return data.data;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title="Fixed Assets"
        description="Asset register foundation — depreciation posting and FX gain/loss deferred (BDT only)"
      >
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading assets…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Code</TableHead>
                <TableHead>Name</TableHead>
                <TableHead>Category</TableHead>
                <TableHead className="text-right">Cost</TableHead>
                <TableHead className="text-right">Accum. Dep.</TableHead>
                <TableHead className="text-right">Book Value</TableHead>
                <TableHead>Status</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={7} className="text-muted-foreground">
                    No fixed assets registered yet.
                  </TableCell>
                </TableRow>
              ) : (
                data.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell className="tabular-nums">{row.asset_code}</TableCell>
                    <TableCell>{row.name}</TableCell>
                    <TableCell>{row.category || "—"}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.acquisition_cost)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.accumulated_depreciation)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.book_value)}
                    </TableCell>
                    <TableCell>{row.status}</TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
