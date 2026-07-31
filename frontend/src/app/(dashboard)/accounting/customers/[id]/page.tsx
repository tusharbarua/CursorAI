"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useMemo, useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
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
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import { useParams } from "next/navigation";

interface PartyRef {
  name: string;
  code?: string | null;
}

interface LedgerSummary {
  closing_balance: number;
  closing_label: string;
}

interface ClassicLedgerRow {
  date?: string | null;
  particulars: string;
  voucher_type: string;
  voucher_number: string;
  debit: number;
  credit: number;
  is_closing?: boolean;
}

interface CustomerProfile {
  customer: PartyRef;
  summary: LedgerSummary;
}

interface CustomerLedger {
  closing_balance: number;
  closing_nature: string;
  closing_label: string;
  classic_rows: ClassicLedgerRow[];
  classic_debit_total: number;
  classic_credit_total: number;
}

export default function AccountingCustomerProfilePage() {
  const params = useParams<{ id: string }>();
  const customerId = Number(params.id);
  const now = new Date();
  const [from, setFrom] = useState(`${now.getFullYear()}-01-01`);
  const [to, setTo] = useState(now.toISOString().slice(0, 10));

  const { data: profile } = useQuery({
    queryKey: ["accounting-customer", customerId],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<CustomerProfile>>(
        `/accounting/customers/${customerId}`
      );
      return data.data;
    },
    enabled: Number.isFinite(customerId),
  });

  const { data: ledger, isLoading } = useQuery({
    queryKey: ["accounting-customer-ledger", customerId, from, to],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<CustomerLedger>>(
        `/accounting/customers/${customerId}/ledger`,
        { params: { from, to } }
      );
      return data.data;
    },
    enabled: Number.isFinite(customerId),
  });

  const download = async (kind: "classic-pdf" | "statement-pdf") => {
    try {
      const res = await api.get(`/accounting/customers/${customerId}/ledger/${kind}`, {
        params: { from, to },
        responseType: "blob",
      });
      const blob = new Blob([res.data], { type: "application/pdf" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `customer-${customerId}-${kind}.pdf`;
      a.click();
      URL.revokeObjectURL(url);
      toast.success("PDF downloaded");
    } catch (err) {
      toast.error(getApiErrorMessage(err, "Failed to download PDF"));
    }
  };

  const closingLabel = useMemo(() => {
    if (!ledger) return "";
    return `BDT ${Number(ledger.closing_balance).toLocaleString(undefined, {
      minimumFractionDigits: 2,
    })} ${ledger.closing_nature} — ${ledger.closing_label}`;
  }, [ledger]);

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title={profile?.customer?.name || "Customer ledger"}
        description={
          profile?.customer
            ? `${profile.customer.code || ""} · ${closingLabel}`
            : "Customer accounting profile"
        }
      >
        <div className="flex flex-wrap gap-2">
          <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptCreate}>
            <Button asChild className="bg-emerald-600 hover:bg-emerald-500">
              <Link href={`/accounting/receipts/new?customer_id=${customerId}`}>
                Record Receipt
              </Link>
            </Button>
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.accounting.advanceAllocate}>
            <Button variant="outline" asChild>
              <Link href={`/accounting/advances?customer_id=${customerId}`}>Apply Advance</Link>
            </Button>
          </PermissionGate>
          <Button variant="outline" asChild>
            <Link href="/accounting/customers">Back</Link>
          </Button>
        </div>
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
        <Button type="button" variant="outline" onClick={() => download("classic-pdf")}>
          Classic Ledger PDF
        </Button>
        <Button type="button" variant="outline" onClick={() => download("statement-pdf")}>
          Modern Statement PDF
        </Button>
      </div>

      {profile?.summary && (
        <div className="flex flex-wrap gap-2">
          <Badge variant="secondary">AR {formatBdtLabel(profile.summary.closing_balance)}</Badge>
          <Badge variant="outline">{profile.summary.closing_label}</Badge>
        </div>
      )}

      {isLoading || !ledger ? (
        <p className="text-sm text-muted-foreground">Loading ledger…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Date</TableHead>
                <TableHead>Particulars</TableHead>
                <TableHead>Vch Type</TableHead>
                <TableHead>Vch No.</TableHead>
                <TableHead className="text-right">Debit</TableHead>
                <TableHead className="text-right">Credit</TableHead>
                <TableHead className="text-right">Balance</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {ledger.classic_rows.map((row, idx) => (
                <TableRow key={idx} className={row.is_closing ? "bg-muted/40" : undefined}>
                  <TableCell>{row.date || ""}</TableCell>
                  <TableCell>{row.particulars}</TableCell>
                  <TableCell>{row.voucher_type}</TableCell>
                  <TableCell>{row.voucher_number}</TableCell>
                  <TableCell className="text-right tabular-nums">
                    {row.debit > 0 ? formatBdtLabel(row.debit) : ""}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {row.credit > 0 ? formatBdtLabel(row.credit) : ""}
                  </TableCell>
                  <TableCell className="text-right text-muted-foreground">
                    {row.is_closing ? closingLabel : ""}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
            <TableFooter>
              <TableRow>
                <TableCell colSpan={4} className="text-right font-semibold">
                  Totals
                </TableCell>
                <TableCell className="text-right font-semibold tabular-nums">
                  {formatBdtLabel(ledger.classic_debit_total)}
                </TableCell>
                <TableCell className="text-right font-semibold tabular-nums">
                  {formatBdtLabel(ledger.classic_credit_total)}
                </TableCell>
                <TableCell />
              </TableRow>
            </TableFooter>
          </Table>
        </div>
      )}
    </div>
  );
}
