"use client";

import Link from "next/link";
import { useMutation, useQuery } from "@tanstack/react-query";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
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
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { formatBdtLabel } from "@/lib/format";
import type { ApiSuccessResponse, ChartOfAccount, PaginatedResponse } from "@/types/api";
import type { Customer } from "@/types/crm";
import type { Invoice, PaymentMethod } from "@/types/invoices";
import type { Project } from "@/types/projects";

type ReceiptType = "invoice_payment" | "customer_advance";

const paymentMethods: { value: PaymentMethod | "other"; label: string }[] = [
  { value: "bank_transfer", label: "Bank transfer" },
  { value: "cash", label: "Cash" },
  { value: "cheque", label: "Cheque" },
  { value: "bkash", label: "bKash / MFS" },
  { value: "nagad", label: "Nagad" },
  { value: "card", label: "Card / gateway" },
  { value: "other", label: "Other" },
];

function newClientRequestId(): string {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) {
    return crypto.randomUUID();
  }
  return `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

export default function RecordReceiptPage() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const clientRequestId = useRef(newClientRequestId());

  const presetCustomerId = searchParams.get("customer_id") || "";
  const [customerId, setCustomerId] = useState(presetCustomerId);
  const [projectId, setProjectId] = useState("");
  const [receiptType, setReceiptType] = useState<ReceiptType>("customer_advance");
  const [invoiceId, setInvoiceId] = useState("");
  const [depositAccountId, setDepositAccountId] = useState("");
  const [amount, setAmount] = useState("");
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod | "other">("bank_transfer");
  const [paymentDate, setPaymentDate] = useState(new Date().toISOString().slice(0, 10));
  const [referenceNo, setReferenceNo] = useState("");
  const [notes, setNotes] = useState("");

  useEffect(() => {
    if (presetCustomerId) setCustomerId(presetCustomerId);
  }, [presetCustomerId]);

  const { data: customers } = useQuery({
    queryKey: ["receipt-customers"],
    queryFn: async () => {
      try {
        const { data } = await api.get<
          ApiSuccessResponse<{
            filter: string;
            rows: Array<{ id: number; code?: string | null; name: string }>;
          }>
        >("/accounting/customers", { params: { filter: "all_customers" } });
        return data.data.rows ?? [];
      } catch {
        const { data } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
          params: { per_page: 100 },
        });
        return data.data;
      }
    },
  });

  const { data: projects } = useQuery({
    queryKey: ["receipt-projects", customerId],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: { customer_id: Number(customerId), per_page: 100 },
      });
      return data.data;
    },
    enabled: Boolean(customerId),
  });

  const { data: invoices } = useQuery({
    queryKey: ["receipt-invoices", customerId],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Invoice>>("/sales/invoices", {
        params: { customer_id: Number(customerId), per_page: 100, sort: "-invoice_date" },
      });
      return data.data.filter(
        (inv) => !["draft", "cancelled", "refunded"].includes(inv.status) && inv.balance_amount > 0
      );
    },
    enabled: Boolean(customerId) && receiptType === "invoice_payment",
  });

  const { data: bankAccounts } = useQuery({
    queryKey: ["receipt-bank-accounts"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<ChartOfAccount[]>>(
        "/accounting/chart-of-accounts",
        { params: { flat: 1 } }
      );
      return data.data.filter(
        (a) => !a.is_group && (a.account_type === "bank" || a.account_type === "cash")
      );
    },
  });

  const selectedInvoice = useMemo(
    () => invoices?.find((i) => String(i.id) === invoiceId),
    [invoices, invoiceId]
  );

  const mutation = useMutation({
    mutationFn: async () => {
      await api.post("/accounting/customer-receipts", {
        customer_id: Number(customerId),
        project_id: projectId ? Number(projectId) : undefined,
        receipt_type: receiptType,
        invoice_id:
          receiptType === "invoice_payment" && invoiceId ? Number(invoiceId) : undefined,
        deposit_account_id: Number(depositAccountId),
        amount: Number(amount),
        payment_method: paymentMethod,
        payment_date: paymentDate,
        reference_no: referenceNo || undefined,
        notes: notes || undefined,
        client_request_id: clientRequestId.current,
      });
    },
    onSuccess: () => {
      toast.success(
        receiptType === "customer_advance"
          ? "Customer advance recorded"
          : "Invoice payment recorded"
      );
      router.push(
        customerId ? `/accounting/customers/${customerId}` : "/accounting/customers"
      );
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to record receipt")),
  });

  const canSubmit =
    Boolean(customerId) &&
    Boolean(depositAccountId) &&
    Number(amount) > 0 &&
    Boolean(paymentDate) &&
    (receiptType === "customer_advance" || Boolean(invoiceId));

  return (
    <div className="flex flex-1 flex-col gap-4 p-4 sm:p-6">
      <PageHeader
        title="Record Receipt"
        description="Record cash received once, either before or after an invoice is posted."
      >
        <Button variant="outline" asChild>
          <Link href="/accounting/customers">Back</Link>
        </Button>
      </PageHeader>

      <PermissionGate
        action={ACTION_PERMISSIONS.accounting.receiptCreate}
        fallback={
          <p className="text-sm text-muted-foreground">
            You do not have permission to record customer receipts.
          </p>
        }
      >
        <div className="mx-auto w-full max-w-2xl space-y-5 rounded-lg border p-4 sm:p-6">
          <div className="space-y-2">
            <Label>Receipt type *</Label>
            <div className="flex flex-wrap gap-2">
              <Button
                type="button"
                variant={receiptType === "invoice_payment" ? "default" : "outline"}
                onClick={() => setReceiptType("invoice_payment")}
              >
                Payment against invoice
              </Button>
              <Button
                type="button"
                variant={receiptType === "customer_advance" ? "default" : "outline"}
                onClick={() => {
                  setReceiptType("customer_advance");
                  setInvoiceId("");
                }}
              >
                Customer advance
              </Button>
            </div>
            <div className="rounded-md border bg-muted/30 p-3 text-sm text-muted-foreground">
              {receiptType === "customer_advance" ? (
                <>
                  <span className="font-medium text-foreground">
                    Scenario A — Advance before invoice post:
                  </span>{" "}
                  Record Customer Advance (Dr Bank/Cash, Cr Customer Advances). After the invoice is
                  posted, Apply Advance; do not record a second bank debit.
                </>
              ) : (
                <>
                  <span className="font-medium text-foreground">
                    Scenario B — Payment after invoice post:
                  </span>{" "}
                  Record Invoice Payment against a posted invoice (Dr Bank/Cash, Cr AR). Do not use
                  the advance workflow for this payment.
                </>
              )}
            </div>
          </div>

          <div className="space-y-2">
            <Label>Customer *</Label>
            <Select
              value={customerId}
              onValueChange={(v) => {
                setCustomerId(v);
                setProjectId("");
                setInvoiceId("");
              }}
            >
              <SelectTrigger>
                <SelectValue placeholder="Select customer" />
              </SelectTrigger>
              <SelectContent>
                {customers?.map((c) => (
                  <SelectItem key={c.id} value={String(c.id)}>
                    {c.code ? `${c.code} — ${c.name}` : c.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className="space-y-2">
            <Label>Project (optional)</Label>
            <Select
              value={projectId || "__none"}
              onValueChange={(v) => setProjectId(v === "__none" ? "" : v)}
              disabled={!customerId}
            >
              <SelectTrigger>
                <SelectValue placeholder="Optional project" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__none">No project</SelectItem>
                {projects?.map((p) => (
                  <SelectItem key={p.id} value={String(p.id)}>
                    {p.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          {receiptType === "invoice_payment" && (
            <div className="space-y-2">
              <Label>Posted invoice *</Label>
              <Select
                value={invoiceId}
                onValueChange={setInvoiceId}
                disabled={!customerId}
              >
                <SelectTrigger>
                  <SelectValue placeholder="Select posted invoice" />
                </SelectTrigger>
                <SelectContent>
                  {invoices?.map((inv) => (
                    <SelectItem key={inv.id} value={String(inv.id)}>
                      {inv.invoice_number} — bal. {formatBdtLabel(inv.balance_amount)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {selectedInvoice && (
                <p className="text-xs text-muted-foreground">
                  Outstanding {formatBdtLabel(selectedInvoice.balance_amount)}
                </p>
              )}
            </div>
          )}

          <div className="space-y-2">
            <Label>Deposit account (Bank / Cash CoA) *</Label>
            <Select value={depositAccountId} onValueChange={setDepositAccountId}>
              <SelectTrigger>
                <SelectValue placeholder="Select account" />
              </SelectTrigger>
              <SelectContent>
                {bankAccounts?.map((a) => (
                  <SelectItem key={a.id} value={String(a.id)}>
                    {a.code} — {a.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <p className="text-xs text-muted-foreground">
              Select the Bank or Cash chart-of-account receiving this payment. A deposit account is
              required; any missing account-mapping error from the API will be shown when recording.
            </p>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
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
              <Label>Payment date *</Label>
              <Input
                type="date"
                value={paymentDate}
                onChange={(e) => setPaymentDate(e.target.value)}
              />
            </div>
          </div>

          <div className="space-y-2">
            <Label>Payment method *</Label>
            <Select
              value={paymentMethod}
              onValueChange={(v) => setPaymentMethod(v as PaymentMethod | "other")}
            >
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

          <div className="space-y-2">
            <Label>Notes</Label>
            <Textarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
          </div>

          <div className="space-y-2">
            <Label>Client request ID</Label>
            <Input value={clientRequestId.current} readOnly className="font-mono text-xs" />
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <Button variant="outline" asChild>
              <Link href="/accounting/customers">Cancel</Link>
            </Button>
            <Button
              className="bg-emerald-600 hover:bg-emerald-500"
              disabled={!canSubmit || mutation.isPending}
              onClick={() => mutation.mutate()}
            >
              {mutation.isPending ? "Saving…" : "Record receipt"}
            </Button>
          </div>
        </div>
      </PermissionGate>
    </div>
  );
}
