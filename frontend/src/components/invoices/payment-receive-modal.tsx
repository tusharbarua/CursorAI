"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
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
import { Textarea } from "@/components/ui/textarea";
import { formatBdt } from "@/lib/format";
import type { Invoice, PaymentMethod, RecordPaymentPayload } from "@/types/invoices";

const paymentMethods: { value: PaymentMethod; label: string }[] = [
  { value: "cash", label: "Cash" },
  { value: "bank_transfer", label: "Bank transfer" },
  { value: "cheque", label: "Cheque" },
  { value: "bkash", label: "bKash" },
  { value: "nagad", label: "Nagad" },
  { value: "card", label: "Online gateway / card" },
];

interface PaymentReceiveModalProps {
  invoice: Invoice;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onSubmit: (payload: RecordPaymentPayload) => Promise<void>;
  loading?: boolean;
}

export function PaymentReceiveModal({
  invoice,
  open,
  onOpenChange,
  onSubmit,
  loading,
}: PaymentReceiveModalProps) {
  const today = new Date().toISOString().slice(0, 10);
  const [amount, setAmount] = useState(String(invoice.balance_amount));
  const [paymentDate, setPaymentDate] = useState(today);
  const [method, setMethod] = useState<PaymentMethod>("bank_transfer");
  const [referenceNo, setReferenceNo] = useState("");
  const [isAdvance, setIsAdvance] = useState(false);
  const [fromAdvance, setFromAdvance] = useState(false);
  const [notes, setNotes] = useState("");

  const handleSubmit = async () => {
    await onSubmit({
      amount: Number(amount),
      payment_date: paymentDate,
      payment_method: method,
      reference_no: referenceNo || undefined,
      is_advance: isAdvance,
      allocated_from_advance: fromAdvance,
      notes: notes || undefined,
    });
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>Receive payment</DialogTitle>
        </DialogHeader>
        <div className="space-y-4">
          <div className="rounded-lg border bg-muted/30 p-3 text-sm">
            <div className="flex justify-between">
              <span className="text-muted-foreground">Invoice</span>
              <span className="font-mono">{invoice.invoice_number}</span>
            </div>
            <div className="mt-1 flex justify-between font-medium">
              <span>Balance due</span>
              <span className="tabular-nums text-emerald-700">{formatBdt(invoice.balance_amount)}</span>
            </div>
          </div>

          <div className="space-y-2">
            <Label>Amount (BDT) *</Label>
            <Input
              type="number"
              min="0.01"
              step="0.01"
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
            />
          </div>

          <div className="space-y-2">
            <Label>Payment date</Label>
            <Input
              type="date"
              value={paymentDate}
              onChange={(e) => setPaymentDate(e.target.value)}
            />
          </div>

          <div className="space-y-2">
            <Label>Payment method *</Label>
            <Select value={method} onValueChange={(v) => setMethod(v as PaymentMethod)}>
              <SelectTrigger>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {paymentMethods.map((m) => (
                  <SelectItem key={m.value} value={m.value}>
                    {m.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className="space-y-2">
            <Label>Reference / cheque / txn no.</Label>
            <Input value={referenceNo} onChange={(e) => setReferenceNo(e.target.value)} />
          </div>

          <div className="flex flex-col gap-3">
            <label className="flex items-center gap-2 text-sm">
              <Checkbox checked={isAdvance} onCheckedChange={(v) => setIsAdvance(!!v)} />
              Record as customer advance
            </label>
            <label className="flex items-center gap-2 text-sm">
              <Checkbox checked={fromAdvance} onCheckedChange={(v) => setFromAdvance(!!v)} />
              Settle from existing advance
            </label>
          </div>

          <div className="space-y-2">
            <Label>Notes</Label>
            <Textarea value={notes} onChange={(e) => setNotes(e.target.value)} rows={2} />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button
            className="bg-emerald-600 hover:bg-emerald-500"
            disabled={loading || !amount || Number(amount) <= 0}
            onClick={handleSubmit}
          >
            Record payment
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
