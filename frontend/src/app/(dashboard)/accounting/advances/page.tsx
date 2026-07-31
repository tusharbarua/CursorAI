"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useSearchParams } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { formatBdtLabel, formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Invoice } from "@/types/invoices";

interface AdvanceRow {
  id: number;
  receipt_number?: string | null;
  payment_number?: string | null;
  payment_date: string;
  amount: number;
  unallocated_amount: number;
  customer_id?: number | null;
  customer?: { id: number; name: string; code?: string | null } | null;
  project?: { id: number; name: string } | null;
}

function newClientRequestId(): string {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) {
    return crypto.randomUUID();
  }
  return `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

export default function CustomerAdvancesPage() {
  const queryClient = useQueryClient();
  const searchParams = useSearchParams();
  const customerIdParam = searchParams.get("customer_id");
  const customerId = customerIdParam ? Number(customerIdParam) : undefined;

  const [applyTarget, setApplyTarget] = useState<AdvanceRow | null>(null);
  const [reverseTarget, setReverseTarget] = useState<AdvanceRow | null>(null);
  const [reverseReason, setReverseReason] = useState("");
  const [invoiceId, setInvoiceId] = useState("");
  const [amount, setAmount] = useState("");
  const [allocationDate, setAllocationDate] = useState(
    new Date().toISOString().slice(0, 10)
  );
  const [notes, setNotes] = useState("");
  const clientRequestId = useRef(newClientRequestId());

  const { data: advances = [], isLoading } = useQuery({
    queryKey: ["customer-advances", customerId ?? "all"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<AdvanceRow[]>>(
        "/accounting/customer-advances",
        { params: { customer_id: customerId || undefined } }
      );
      return data.data;
    },
  });

  const advanceCustomerId = applyTarget?.customer_id ?? applyTarget?.customer?.id;

  const { data: invoices } = useQuery({
    queryKey: ["advance-allocate-invoices", advanceCustomerId],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Invoice>>("/sales/invoices", {
        params: {
          customer_id: advanceCustomerId,
          per_page: 100,
          sort: "-invoice_date",
        },
      });
      return data.data.filter(
        (inv) => !["draft", "cancelled", "refunded"].includes(inv.status) && inv.balance_amount > 0
      );
    },
    enabled: Boolean(advanceCustomerId) && Boolean(applyTarget),
  });

  const selectedInvoice = useMemo(
    () => invoices?.find((i) => String(i.id) === invoiceId),
    [invoices, invoiceId]
  );

  useEffect(() => {
    if (!applyTarget) return;
    setInvoiceId("");
    setAmount(String(applyTarget.unallocated_amount));
    setNotes("");
    clientRequestId.current = newClientRequestId();
  }, [applyTarget]);

  const allocateMutation = useMutation({
    mutationFn: async () => {
      if (!applyTarget) return;
      await api.post(`/accounting/customer-advances/${applyTarget.id}/allocate`, {
        invoice_id: Number(invoiceId),
        amount: Number(amount),
        allocation_date: allocationDate || undefined,
        notes: notes || undefined,
        client_request_id: clientRequestId.current,
      });
    },
    onSuccess: () => {
      toast.success("Advance applied to invoice");
      setApplyTarget(null);
      queryClient.invalidateQueries({ queryKey: ["customer-advances"] });
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to allocate advance")),
  });

  const reverseMutation = useMutation({
    mutationFn: async () => {
      if (!reverseTarget) return;
      await api.post(`/accounting/customer-advances/${reverseTarget.id}/reverse`, {
        reason: reverseReason.trim(),
      });
    },
    onSuccess: () => {
      toast.success("Customer advance reversed");
      setReverseTarget(null);
      setReverseReason("");
      queryClient.invalidateQueries({ queryKey: ["customer-advances"] });
      queryClient.invalidateQueries({ queryKey: ["invoice"] });
      queryClient.invalidateQueries({ queryKey: ["invoices"] });
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to reverse advance")),
  });

  const downloadPdf = async (paymentId: number) => {
    try {
      const res = await api.get(`/accounting/customer-receipts/${paymentId}/pdf`, {
        responseType: "blob",
      });
      const blob = new Blob([res.data], { type: "application/pdf" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `receipt-${paymentId}.pdf`;
      a.click();
      URL.revokeObjectURL(url);
      toast.success("Receipt PDF downloaded");
    } catch (err) {
      toast.error(getApiErrorMessage(err, "Failed to download PDF"));
    }
  };

  const maxAllocatable = Math.min(
    applyTarget?.unallocated_amount ?? 0,
    selectedInvoice?.balance_amount ?? Number.POSITIVE_INFINITY
  );

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title="Customer Advances"
        description="Unallocated customer advances / unapplied receipts"
      >
        <div className="flex flex-wrap gap-2">
          <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptCreate}>
            <Button asChild className="bg-emerald-600 hover:bg-emerald-500">
              <Link
                href={
                  customerId
                    ? `/accounting/receipts/new?customer_id=${customerId}`
                    : "/accounting/receipts/new"
                }
              >
                Record Receipt
              </Link>
            </Button>
          </PermissionGate>
          <Button variant="outline" asChild>
            <Link href="/accounting/customers">Back</Link>
          </Button>
        </div>
      </PageHeader>

      {customerId ? (
        <p className="text-sm text-muted-foreground">
          Filtered to customer #{customerId}.{" "}
          <Link href="/accounting/advances" className="text-emerald-700 underline-offset-2 hover:underline">
            Show all
          </Link>
        </p>
      ) : null}

      {isLoading ? (
        <p className="text-sm text-muted-foreground">Loading advances…</p>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Receipt #</TableHead>
                <TableHead>Date</TableHead>
                <TableHead>Customer</TableHead>
                <TableHead>Project</TableHead>
                <TableHead className="text-right">Amount</TableHead>
                <TableHead className="text-right">Unallocated</TableHead>
                <TableHead className="text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {advances.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={7} className="text-center text-muted-foreground">
                    No unallocated advances
                  </TableCell>
                </TableRow>
              ) : (
                advances.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell className="font-mono text-sm">
                      {row.receipt_number || row.payment_number || row.id}
                    </TableCell>
                    <TableCell>{formatDate(row.payment_date)}</TableCell>
                    <TableCell>
                      {row.customer
                        ? `${row.customer.code ? `${row.customer.code} — ` : ""}${row.customer.name}`
                        : "—"}
                    </TableCell>
                    <TableCell>{row.project?.name || "—"}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdtLabel(row.amount)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums font-medium">
                      {formatBdtLabel(row.unallocated_amount)}
                    </TableCell>
                    <TableCell className="text-right">
                      <div className="flex justify-end gap-2">
                        <Button variant="outline" size="sm" onClick={() => downloadPdf(row.id)}>
                          PDF
                        </Button>
                        <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptCreate}>
                          <Button size="sm" onClick={() => setApplyTarget(row)}>
                            Apply
                          </Button>
                        </PermissionGate>
                        <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptReverse}>
                          <Button
                            variant="destructive"
                            size="sm"
                            onClick={() => {
                              setReverseReason("");
                              setReverseTarget(row);
                            }}
                          >
                            Reverse
                          </Button>
                        </PermissionGate>
                      </div>
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </div>
      )}

      <Dialog open={Boolean(applyTarget)} onOpenChange={(open) => !open && setApplyTarget(null)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>Apply advance to invoice</DialogTitle>
          </DialogHeader>
          {applyTarget && (
            <div className="space-y-4">
              <div className="rounded-lg border bg-muted/30 p-3 text-sm">
                <div className="flex justify-between">
                  <span className="text-muted-foreground">Advance</span>
                  <span className="font-mono">
                    {applyTarget.receipt_number || applyTarget.payment_number}
                  </span>
                </div>
                <div className="mt-1 flex justify-between font-medium">
                  <span>Available</span>
                  <span className="tabular-nums">
                    {formatBdtLabel(applyTarget.unallocated_amount)}
                  </span>
                </div>
              </div>

              <div className="space-y-2">
                <Label>Posted invoice *</Label>
                <Select value={invoiceId} onValueChange={setInvoiceId}>
                  <SelectTrigger>
                    <SelectValue placeholder="Select invoice" />
                  </SelectTrigger>
                  <SelectContent>
                    {invoices?.map((inv) => (
                      <SelectItem key={inv.id} value={String(inv.id)}>
                        {inv.invoice_number} — bal. {formatBdtLabel(inv.balance_amount)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-2">
                <Label>Amount to apply (BDT) *</Label>
                <Input
                  type="number"
                  min="0.01"
                  step="0.01"
                  max={maxAllocatable || undefined}
                  value={amount}
                  onChange={(e) => setAmount(e.target.value)}
                />
                {selectedInvoice && (
                  <p className="text-xs text-muted-foreground">
                    Invoice balance {formatBdtLabel(selectedInvoice.balance_amount)}. Max{" "}
                    {formatBdtLabel(maxAllocatable)}.
                  </p>
                )}
              </div>

              <div className="space-y-2">
                <Label>Allocation date</Label>
                <Input
                  type="date"
                  value={allocationDate}
                  onChange={(e) => setAllocationDate(e.target.value)}
                />
              </div>

              <div className="space-y-2">
                <Label>Notes</Label>
                <Textarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
              </div>
            </div>
          )}
          <DialogFooter>
            <Button variant="outline" onClick={() => setApplyTarget(null)}>
              Cancel
            </Button>
            <Button
              className="bg-emerald-600 hover:bg-emerald-500"
              disabled={
                allocateMutation.isPending ||
                !invoiceId ||
                !amount ||
                Number(amount) <= 0 ||
                Number(amount) > maxAllocatable + 0.0001
              }
              onClick={() => allocateMutation.mutate()}
            >
              {allocateMutation.isPending ? "Applying…" : "Apply advance"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog
        open={Boolean(reverseTarget)}
        onOpenChange={(open) => {
          if (!open && !reverseMutation.isPending) {
            setReverseTarget(null);
            setReverseReason("");
          }
        }}
      >
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>Reverse customer advance</DialogTitle>
          </DialogHeader>
          <div className="space-y-4">
            <p className="text-sm text-muted-foreground">
              This posts a reversal for receipt{" "}
              <span className="font-mono text-foreground">
                {reverseTarget?.receipt_number || reverseTarget?.payment_number || reverseTarget?.id}
              </span>
              . It does not delete the accounting record.
            </p>
            <div className="space-y-2">
              <Label htmlFor="advance-reverse-reason">Reason *</Label>
              <Textarea
                id="advance-reverse-reason"
                rows={3}
                value={reverseReason}
                onChange={(event) => setReverseReason(event.target.value)}
                placeholder="Explain why this receipt is being reversed"
              />
              <p className="text-xs text-muted-foreground">At least 5 characters.</p>
            </div>
          </div>
          <DialogFooter>
            <Button
              variant="outline"
              onClick={() => setReverseTarget(null)}
              disabled={reverseMutation.isPending}
            >
              Cancel
            </Button>
            <Button
              variant="destructive"
              disabled={reverseMutation.isPending || reverseReason.trim().length < 5}
              onClick={() => reverseMutation.mutate()}
            >
              {reverseMutation.isPending ? "Reversing…" : "Reverse advance"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
