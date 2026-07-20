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
import api from "@/lib/api";
import { downloadAccountingCsv } from "@/lib/accounting-export";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface TrialBalanceRow {
  account_id: number;
  code: string;
  name: string;
  debit: number;
  credit: number;
}

export default function TrialBalancePage() {
  const [asOf, setAsOf] = useState(new Date().toISOString().slice(0, 10));

  const { data = [], isLoading, refetch } = useQuery({
    queryKey: ["trial-balance", asOf],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<TrialBalanceRow[]>>(
        "/accounting/reports/trial-balance",
        { params: { as_of: asOf } }
      );
      return data.data;
    },
  });

  const totalDebit = data.reduce((s, r) => s + Number(r.debit || 0), 0);
  const totalCredit = data.reduce((s, r) => s + Number(r.credit || 0), 0);

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader title="Trial Balance" description="Posted account balances as of selected date">
        <Button variant="outline" asChild>
          <Link href="/accounting">Back</Link>
        </Button>
      </PageHeader>

      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <Label>As of</Label>
          <Input type="date" value={asOf} onChange={(e) => setAsOf(e.target.value)} />
        </div>
        <Button type="button" onClick={() => refetch()}>
          Refresh
        </Button>
        <Button
          type="button"
          variant="outline"
          onClick={async () => {
            try {
              await downloadAccountingCsv(
                "/accounting/reports/export/trial-balance",
                { as_of: asOf },
                `trial-balance-${asOf}.csv`
              );
              toast.success("CSV downloaded");
            } catch {
              toast.error("Failed to export trial balance");
            }
          }}
        >
          <Download className="mr-2 h-4 w-4" />
          Export CSV
        </Button>
      </div>

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Code</TableHead>
                <TableHead>Account</TableHead>
                <TableHead className="text-right">Debit</TableHead>
                <TableHead className="text-right">Credit</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.map((row) => (
                <TableRow key={row.account_id}>
                  <TableCell className="tabular-nums">
                    <Link
                      href={`/accounting/ledger/${row.account_id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {row.code}
                    </Link>
                  </TableCell>
                  <TableCell>{row.name}</TableCell>
                  <TableCell className="text-right tabular-nums">
                    {Number(row.debit) > 0 ? formatBdtLabel(row.debit) : ""}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {Number(row.credit) > 0 ? formatBdtLabel(row.credit) : ""}
                  </TableCell>
                </TableRow>
              ))}
              <TableRow className="font-semibold">
                <TableCell colSpan={2} className="text-right">
                  Totals
                </TableCell>
                <TableCell className="text-right tabular-nums">{formatBdtLabel(totalDebit)}</TableCell>
                <TableCell className="text-right tabular-nums">{formatBdtLabel(totalCredit)}</TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
