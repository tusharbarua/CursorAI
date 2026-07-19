"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { useParams } from "next/navigation";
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
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";

interface LedgerAccountRef {
  code: string;
  name: string;
}

interface LedgerMovement {
  date: string;
  entry_number: string;
  narration: string;
  debit: number;
  credit: number;
  balance: number;
}

interface AccountLedgerResponse {
  account: LedgerAccountRef;
  opening_balance?: number;
  current_balance?: number;
  movements?: LedgerMovement[];
}

export default function AccountLedgerPage() {
  const params = useParams<{ accountId: string }>();
  const accountId = Number(params.accountId);
  const now = new Date();
  const [from, setFrom] = useState(`${now.getFullYear()}-01-01`);
  const [to, setTo] = useState(now.toISOString().slice(0, 10));

  const { data, isLoading } = useQuery({
    queryKey: ["accounting-account-ledger", accountId, from, to],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<AccountLedgerResponse>>(
        `/accounting/reports/ledger/${accountId}`,
        { params: { from_date: from, to_date: to } }
      );
      return data.data;
    },
    enabled: Number.isFinite(accountId),
  });

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title={data?.account ? `${data.account.code} — ${data.account.name}` : "Account ledger"}
        description="Posted journal movements for this GL account"
      >
        <Button variant="outline" asChild>
          <Link href="/accounting/trial-balance">Back</Link>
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
      </div>

      {data?.account && (
        <p className="text-sm text-muted-foreground">
          Opening {formatBdtLabel(Number(data.opening_balance || 0))} · Current{" "}
          {formatBdtLabel(Number(data.current_balance || 0))}
        </p>
      )}

      {isLoading || !data ? (
        <p className="text-sm text-muted-foreground">Loading register…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Date</TableHead>
                <TableHead>Entry</TableHead>
                <TableHead>Narration</TableHead>
                <TableHead className="text-right">Debit</TableHead>
                <TableHead className="text-right">Credit</TableHead>
                <TableHead className="text-right">Balance</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {(data.movements || []).map((row, idx) => (
                <TableRow key={idx}>
                  <TableCell>{row.date}</TableCell>
                  <TableCell className="tabular-nums">{row.entry_number}</TableCell>
                  <TableCell>{row.narration}</TableCell>
                  <TableCell className="text-right tabular-nums">
                    {row.debit > 0 ? formatBdtLabel(row.debit) : ""}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {row.credit > 0 ? formatBdtLabel(row.credit) : ""}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {formatBdtLabel(row.balance)}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
}
