"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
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
import api from "@/lib/api";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type {
  LedgerReport,
  StoreSupplierLedgerEntryPayload,
  SupplierLedgerEntryRecord,
  SupplierLedgerEntryType,
} from "@/types/crm";

const ENTRY_TYPE_OPTIONS: { value: SupplierLedgerEntryType; label: string }[] = [
  { value: "payment_made", label: "Payment made" },
  { value: "supplier_due", label: "Supplier due" },
  { value: "advance_paid", label: "Advance paid" },
];

const ENTRY_TYPE_LABELS: Record<string, string> = {
  payment_made: "Payment made",
  supplier_due: "Supplier due",
  advance_paid: "Advance paid",
  po_approved: "Purchase order approved",
};

function entryTypeLabel(entryType?: string): string {
  if (!entryType) return "—";
  return ENTRY_TYPE_LABELS[entryType] ?? entryType.replace(/_/g, " ");
}

function formatSignedBalance(value: number): string {
  if (value > 0) return `+${formatBdt(value)}`;
  if (value < 0) return `-${formatBdt(Math.abs(value))}`;
  return formatBdt(0);
}

interface SupplierLedgerPanelProps {
  supplierId: string;
  ledger?: LedgerReport;
  canEdit?: boolean;
}

interface EntryFormState {
  transaction_date: string;
  entry_type: SupplierLedgerEntryType;
  amount: string;
  reference: string;
  description: string;
  notes: string;
}

function emptyFormState(): EntryFormState {
  return {
    transaction_date: new Date().toISOString().slice(0, 10),
    entry_type: "payment_made",
    amount: "",
    reference: "",
    description: "",
    notes: "",
  };
}

export function SupplierLedgerPanel({
  supplierId,
  ledger,
  canEdit = true,
}: SupplierLedgerPanelProps) {
  const queryClient = useQueryClient();
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingEntry, setEditingEntry] = useState<SupplierLedgerEntryRecord | null>(null);
  const [form, setForm] = useState<EntryFormState>(emptyFormState);

  const invalidateLedger = () => {
    queryClient.invalidateQueries({ queryKey: ["supplier-ledger", supplierId] });
  };

  const saveMutation = useMutation({
    mutationFn: async (payload: StoreSupplierLedgerEntryPayload) => {
      if (editingEntry) {
        const { data: res } = await api.put<ApiSuccessResponse<SupplierLedgerEntryRecord>>(
          `/procurement/suppliers/${supplierId}/ledger-entries/${editingEntry.id}`,
          payload
        );
        return res.data;
      }

      const { data: res } = await api.post<ApiSuccessResponse<SupplierLedgerEntryRecord>>(
        `/procurement/suppliers/${supplierId}/ledger-entries`,
        payload
      );
      return res.data;
    },
    onSuccess: () => {
      const wasEdit = !!editingEntry;
      invalidateLedger();
      setDialogOpen(false);
      setEditingEntry(null);
      setForm(emptyFormState());
      toast.success(wasEdit ? "Ledger entry updated" : "Ledger entry added");
    },
    onError: () => toast.error("Failed to save ledger entry"),
  });

  const deleteMutation = useMutation({
    mutationFn: async (entryId: number) => {
      await api.delete(`/procurement/suppliers/${supplierId}/ledger-entries/${entryId}`);
    },
    onSuccess: () => {
      invalidateLedger();
      toast.success("Ledger entry deleted");
    },
    onError: () => toast.error("Failed to delete ledger entry"),
  });

  const openCreateDialog = () => {
    setEditingEntry(null);
    setForm(emptyFormState());
    setDialogOpen(true);
  };

  const openEditDialog = (entry: LedgerReport["movements"][number]) => {
    if (!entry.is_editable || typeof entry.id !== "number") return;

    setEditingEntry({
      id: entry.id,
      supplier_id: Number(supplierId),
      transaction_date: entry.date,
      entry_type: (entry.entry_type ?? "payment_made") as SupplierLedgerEntryType,
      source_type: entry.source_type ?? "MANUAL",
      reference: entry.reference,
      description: entry.description,
      notes: entry.notes ?? null,
      debit: entry.debit,
      credit: entry.credit,
      amount: Math.max(entry.debit, entry.credit),
      is_editable: true,
    });
    setForm({
      transaction_date: entry.date,
      entry_type: (entry.entry_type ?? "payment_made") as SupplierLedgerEntryType,
      amount: String(Math.max(entry.debit, entry.credit) || ""),
      reference: entry.reference ?? "",
      description: entry.description ?? "",
      notes: entry.notes ?? "",
    });
    setDialogOpen(true);
  };

  const handleSubmit = () => {
    const amount = Number(form.amount);
    if (!form.transaction_date || !amount || amount <= 0) {
      toast.error("Enter a valid date and amount");
      return;
    }

    saveMutation.mutate({
      transaction_date: form.transaction_date,
      entry_type: form.entry_type,
      amount,
      reference: form.reference || undefined,
      description: form.description || undefined,
      notes: form.notes || undefined,
    });
  };

  return (
    <div className="space-y-4">
      {canEdit && (
        <div className="flex justify-end">
          <Button type="button" onClick={openCreateDialog}>
            <Plus className="mr-2 h-4 w-4" />
            Add transaction
          </Button>
        </div>
      )}

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Supplier account statement</CardTitle>
          {ledger && (
            <p className="text-sm text-muted-foreground">
              Opening net {formatSignedBalance(ledger.opening_net_balance ?? -ledger.opening_balance)} →
              Closing {formatSignedBalance(ledger.closing_balance)}
            </p>
          )}
        </CardHeader>
        <CardContent className="p-0">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Date</TableHead>
                <TableHead>Reference</TableHead>
                <TableHead>Description</TableHead>
                <TableHead className="text-right">Debit</TableHead>
                <TableHead className="text-right">Credit</TableHead>
                <TableHead className="text-right">Running balance</TableHead>
                {canEdit && <TableHead className="w-24" />}
              </TableRow>
            </TableHeader>
            <TableBody>
              {!ledger?.movements?.length && (
                <TableRow>
                  <TableCell colSpan={canEdit ? 7 : 6} className="text-center text-muted-foreground">
                    No ledger entries
                  </TableCell>
                </TableRow>
              )}
              {ledger?.movements?.map((entry, index) => (
                <TableRow key={`${entry.reference}-${entry.id ?? index}`}>
                  <TableCell>{formatDate(entry.date)}</TableCell>
                  <TableCell className="font-mono text-sm">{entry.reference || "—"}</TableCell>
                  <TableCell>
                    <div>{entry.description || entryTypeLabel(entry.entry_type ?? entry.type)}</div>
                    {entry.notes && (
                      <div className="text-xs text-muted-foreground">{entry.notes}</div>
                    )}
                    {entry.source_type && entry.source_type !== "MANUAL" && (
                      <div className="text-xs uppercase text-muted-foreground">{entry.source_type}</div>
                    )}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {entry.debit ? formatBdt(entry.debit) : "—"}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">
                    {entry.credit ? formatBdt(entry.credit) : "—"}
                  </TableCell>
                  <TableCell className="text-right tabular-nums font-medium">
                    {entry.balance != null ? formatSignedBalance(entry.balance) : "—"}
                  </TableCell>
                  {canEdit && (
                    <TableCell>
                      {entry.is_editable && typeof entry.id === "number" ? (
                        <div className="flex justify-end gap-1">
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            onClick={() => openEditDialog(entry)}
                          >
                            <Pencil className="h-4 w-4" />
                          </Button>
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            onClick={() => deleteMutation.mutate(entry.id as number)}
                            disabled={deleteMutation.isPending}
                          >
                            <Trash2 className="h-4 w-4 text-red-600" />
                          </Button>
                        </div>
                      ) : null}
                    </TableCell>
                  )}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{editingEntry ? "Edit transaction" : "Add transaction"}</DialogTitle>
          </DialogHeader>
          <div className="grid gap-4 py-2">
            <div className="space-y-2">
              <Label htmlFor="transaction_date">Date</Label>
              <Input
                id="transaction_date"
                type="date"
                value={form.transaction_date}
                onChange={(e) => setForm((prev) => ({ ...prev, transaction_date: e.target.value }))}
              />
            </div>
            <div className="space-y-2">
              <Label>Type</Label>
              <Select
                value={form.entry_type}
                onValueChange={(value) =>
                  setForm((prev) => ({ ...prev, entry_type: value as SupplierLedgerEntryType }))
                }
              >
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {ENTRY_TYPE_OPTIONS.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-2">
              <Label htmlFor="amount">Amount (BDT)</Label>
              <Input
                id="amount"
                type="number"
                min={0}
                step="0.01"
                value={form.amount}
                onChange={(e) => setForm((prev) => ({ ...prev, amount: e.target.value }))}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="reference">Reference</Label>
              <Input
                id="reference"
                value={form.reference}
                onChange={(e) => setForm((prev) => ({ ...prev, reference: e.target.value }))}
                placeholder="Bank transfer, PO number, etc."
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="description">Description</Label>
              <Input
                id="description"
                value={form.description}
                onChange={(e) => setForm((prev) => ({ ...prev, description: e.target.value }))}
                placeholder="Optional short description"
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="notes">Notes</Label>
              <Textarea
                id="notes"
                value={form.notes}
                onChange={(e) => setForm((prev) => ({ ...prev, notes: e.target.value }))}
                rows={3}
              />
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDialogOpen(false)}>
              Cancel
            </Button>
            <Button onClick={handleSubmit} disabled={saveMutation.isPending}>
              {saveMutation.isPending ? "Saving…" : editingEntry ? "Update" : "Add entry"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

export function SupplierBalanceSummary({ ledger }: { ledger?: LedgerReport }) {
  if (!ledger?.summary) return null;

  const { amount_we_owe, advance_balance, net_balance } = ledger.summary;

  return (
    <Card>
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Current supplier position</CardTitle>
      </CardHeader>
      <CardContent className="grid gap-4 sm:grid-cols-3">
        <div>
          <p className="text-sm text-muted-foreground">Amount we owe supplier</p>
          <p className="text-xl font-semibold tabular-nums">{formatBdt(amount_we_owe)}</p>
        </div>
        <div>
          <p className="text-sm text-muted-foreground">Advance balance held by supplier</p>
          <p className="text-xl font-semibold tabular-nums">{formatBdt(advance_balance)}</p>
        </div>
        <div>
          <p className="text-sm text-muted-foreground">Net balance</p>
          <p className="text-xl font-semibold tabular-nums">{formatSignedBalance(net_balance)}</p>
          <p className="mt-1 text-xs text-muted-foreground">
            {net_balance > 0
              ? "Supplier owes us materials/services (advance held)."
              : net_balance < 0
                ? "We owe the supplier payment."
                : "Settled position."}
          </p>
        </div>
      </CardContent>
    </Card>
  );
}
