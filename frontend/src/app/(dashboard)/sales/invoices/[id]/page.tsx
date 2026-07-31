"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams } from "next/navigation";
import {
  Download,
  Mail,
  Plus,
  Send,
  Trash2,
  XCircle,
} from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { InvoicePdfPreview } from "@/components/invoices/invoice-pdf-preview";
import { InvoiceStatusBadge } from "@/components/invoices/invoice-status-badge";
import { PaymentReceiveModal } from "@/components/invoices/payment-receive-modal";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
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
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { fetchInvoicePdfBlob, openPdfBlob } from "@/lib/invoice-api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { Invoice, InvoiceLine, InvoicePayment, RecordPaymentPayload } from "@/types/invoices";

interface PostingReadiness {
  ready: boolean;
  blockers: string[];
  checks: Array<{ key: string; label: string; ok: boolean; detail: string }>;
  suggested_action?: string | null;
}

export default function InvoiceDetailPage() {
  const params = useParams();
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState("details");
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [reversePayment, setReversePayment] = useState<InvoicePayment | null>(null);
  const [reverseReason, setReverseReason] = useState("");
  const [emailOpen, setEmailOpen] = useState(false);
  const [emailTo, setEmailTo] = useState("");
  const [lines, setLines] = useState<InvoiceLine[]>([]);
  const [notes, setNotes] = useState("");
  const canEditDraft = useCanPerformAction(ACTION_PERMISSIONS.invoice.update);

  const { data: invoice, isLoading } = useQuery({
    queryKey: ["invoice", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Invoice>>(`/sales/invoices/${id}`);
      return res.data;
    },
  });

  const { data: readiness } = useQuery({
    queryKey: ["invoice-posting-readiness", id],
    enabled: Boolean(invoice) && invoice?.status === "draft",
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<PostingReadiness>>(
        `/sales/invoices/${id}/posting-readiness`
      );
      return res.data;
    },
  });

  useEffect(() => {
    if (invoice) {
      setLines(invoice.lines ?? []);
      setNotes(invoice.notes ?? "");
      setEmailTo(invoice.customer?.email ?? "");
    }
  }, [invoice]);

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ["invoice", id] });
    queryClient.invalidateQueries({ queryKey: ["invoice-posting-readiness", id] });
    queryClient.invalidateQueries({ queryKey: ["invoices"] });
    queryClient.invalidateQueries({ queryKey: ["invoices-aging"] });
  };

  const saveMutation = useMutation({
    mutationFn: () =>
      api.put(`/sales/invoices/${id}`, {
        notes,
        lines: lines.map((l, i) => ({ ...l, line_number: i + 1 })),
      }),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Save failed")),
  });

  const postMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/post`),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice posted to AR & accounting");
    },
    onError: (err) => {
      const backend = getApiErrorMessage(err, "Post failed");
      const friendly = backend.toLowerCase().includes("financial year")
        ? `Invoice could not be posted: ${backend}`
        : `Invoice could not be posted: ${backend}`;
      toast.error(friendly);
    },
  });

  const paymentMutation = useMutation({
    mutationFn: (payload: RecordPaymentPayload) =>
      api.post(`/sales/invoices/${id}/payments`, payload),
    onSuccess: () => {
      setPaymentOpen(false);
      invalidate();
      toast.success("Payment recorded");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Payment failed")),
  });

  const reverseReceiptMutation = useMutation({
    mutationFn: async () => {
      if (!reversePayment) return;
      await api.post(`/accounting/customer-receipts/${reversePayment.id}/reverse`, {
        reason: reverseReason.trim(),
      });
    },
    onSuccess: () => {
      setReversePayment(null);
      setReverseReason("");
      invalidate();
      toast.success("Receipt reversed");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to reverse receipt")),
  });

  const emailMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/email`, { email: emailTo }),
    onSuccess: () => {
      setEmailOpen(false);
      invalidate();
      toast.success("Invoice emailed");
    },
    onError: () => toast.error("Email failed"),
  });

  const cancelMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/cancel`, { reason: "Cancelled by user" }),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice cancelled");
    },
  });

  const revisionMutation = useMutation({
    mutationFn: () =>
      api.post(`/sales/invoices/${id}/revision`, { change_summary: "Revised invoice" }),
    onSuccess: () => {
      invalidate();
      toast.success("Revision snapshot created");
    },
  });

  const downloadPdf = async () => {
    const blob = await fetchInvoicePdfBlob(id, true);
    openPdfBlob(blob, `${invoice?.invoice_number}.pdf`);
  };

  const addLine = () =>
    setLines([
      ...lines,
      { description: "", quantity: 1, unit: "pcs", unit_price: 0, vat_rate: invoice?.vat_rate ?? 15 },
    ]);

  if (isLoading || !invoice) {
    return (
      <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
        Loading invoice…
      </div>
    );
  }

  const isDraft = invoice.status === "draft";
  const canPay = !["draft", "cancelled", "paid", "refunded"].includes(invoice.status);
  const postBlocked = Boolean(isDraft && readiness && !readiness.ready);
  const postBlockReason = readiness?.blockers?.[0];

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title={invoice.invoice_number}
        description={`${invoice.customer?.name ?? "Customer"} · Mushak ${invoice.mushak_challan_no ?? "—"}`}
      >
        <div className="flex flex-wrap gap-2">
          <InvoiceStatusBadge status={invoice.status} />
          <PermissionGate action={ACTION_PERMISSIONS.invoice.post}>
            {isDraft && (
              <Button
                className="bg-emerald-600 hover:bg-emerald-500"
                onClick={() => postMutation.mutate()}
                disabled={postMutation.isPending || postBlocked}
                title={postBlocked ? postBlockReason : undefined}
              >
                <Send className="mr-2 h-4 w-4" />
                Post invoice
              </Button>
            )}
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.invoice.payment}>
            {canPay && invoice.balance_amount > 0 && (
              <Button variant="outline" onClick={() => setPaymentOpen(true)}>
                Receive payment
              </Button>
            )}
          </PermissionGate>
          <Button variant="outline" onClick={downloadPdf}>
            <Download className="mr-2 h-4 w-4" />
            PDF
          </Button>
          <PermissionGate action={ACTION_PERMISSIONS.invoice.email}>
            <Button variant="outline" onClick={() => setEmailOpen(true)}>
              <Mail className="mr-2 h-4 w-4" />
              Email
            </Button>
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.invoice.update}>
            {isDraft && (
              <Button
                variant="outline"
                onClick={() => saveMutation.mutate()}
                disabled={saveMutation.isPending}
              >
                Save
              </Button>
            )}
          </PermissionGate>
        </div>
      </PageHeader>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        {[
          { label: "Subtotal", value: invoice.subtotal },
          { label: "Discount", value: invoice.discount_amount },
          { label: `VAT (${invoice.vat_rate}%)`, value: invoice.vat_amount },
          { label: "Grand total", value: invoice.total_amount },
          { label: "Balance due", value: invoice.balance_amount },
        ].map((item) => (
          <Card key={item.label}>
            <CardHeader className="pb-2">
              <CardTitle className="text-xs font-medium text-muted-foreground">
                {item.label}
              </CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-lg font-semibold tabular-nums">{formatBdt(item.value)}</div>
            </CardContent>
          </Card>
        ))}
      </div>

      {isDraft && readiness && (
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-base">Posting readiness</CardTitle>
          </CardHeader>
          <CardContent className="space-y-3">
            <p className={`text-sm ${readiness.ready ? "text-emerald-700" : "text-amber-700"}`}>
              {readiness.ready
                ? "All checks passed. This invoice can be posted."
                : "Posting is blocked until the issues below are resolved."}
            </p>
            <ul className="space-y-1 text-sm">
              {readiness.checks.map((check) => (
                <li key={check.key} className="flex gap-2">
                  <span className={check.ok ? "text-emerald-600" : "text-destructive"}>
                    {check.ok ? "✓" : "✗"}
                  </span>
                  <span>
                    <span className="font-medium">{check.label}</span>
                    {check.detail ? (
                      <span className="text-muted-foreground"> — {check.detail}</span>
                    ) : null}
                  </span>
                </li>
              ))}
            </ul>
            {!readiness.ready && (
              <p className="text-sm text-muted-foreground">
                {readiness.suggested_action}{" "}
                <Link
                  className="underline"
                  href="/accounting/settings/financial-years"
                >
                  Open Financial Years & Periods
                </Link>
              </p>
            )}
          </CardContent>
        </Card>
      )}

      <div className="grid gap-4 text-sm text-muted-foreground sm:grid-cols-4">
        <div>
          <span className="font-medium text-foreground">Invoice date:</span>{" "}
          {formatDate(invoice.invoice_date)}
        </div>
        <div>
          <span className="font-medium text-foreground">Due date:</span>{" "}
          {invoice.due_date ? formatDate(invoice.due_date) : "—"}
        </div>
        <div>
          <span className="font-medium text-foreground">Paid:</span>{" "}
          {formatBdt(invoice.paid_amount)}
        </div>
        <div>
          <span className="font-medium text-foreground">Type:</span>{" "}
          <span className="capitalize">{invoice.invoice_type.replace(/_/g, " ")}</span>
        </div>
      </div>

      {invoice.customer?.bin_number && (
        <p className="text-sm text-muted-foreground">
          Customer BIN: {invoice.customer.bin_number}
          {invoice.customer.tin_number ? ` · TIN: ${invoice.customer.tin_number}` : ""}
        </p>
      )}

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="details">Line items</TabsTrigger>
          <TabsTrigger value="payments">Payments</TabsTrigger>
          <TabsTrigger value="pdf">PDF preview</TabsTrigger>
          <TabsTrigger value="actions">Actions</TabsTrigger>
        </TabsList>

        <TabsContent value="details" className="space-y-4">
          <div className="rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Description</TableHead>
                  <TableHead className="text-right">Qty</TableHead>
                  <TableHead>Unit</TableHead>
                  <TableHead className="text-right">Rate</TableHead>
                  <TableHead className="text-right">VAT</TableHead>
                  <TableHead className="text-right">Total</TableHead>
                  {isDraft && canEditDraft && <TableHead />}
                </TableRow>
              </TableHeader>
              <TableBody>
                {lines.map((line, idx) => (
                  <TableRow key={idx}>
                    <TableCell>
                      {isDraft ? (
                        canEditDraft ? (
                          <Input
                          value={line.description}
                          onChange={(e) => {
                            const next = [...lines];
                            next[idx] = { ...line, description: e.target.value };
                            setLines(next);
                          }}
                        />
                        ) : (
                          line.description
                        )
                      ) : (
                        line.description
                      )}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">{line.quantity}</TableCell>
                    <TableCell>{line.unit}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdt(line.unit_price)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdt(line.vat_amount ?? 0)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums font-medium">
                      {formatBdt(line.line_total ?? 0)}
                    </TableCell>
                    {isDraft && canEditDraft && (
                      <TableCell>
                        <Button
                          variant="ghost"
                          size="icon"
                          onClick={() => setLines(lines.filter((_, i) => i !== idx))}
                        >
                          <Trash2 className="h-4 w-4 text-red-500" />
                        </Button>
                      </TableCell>
                    )}
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          {isDraft && canEditDraft && (
            <Button variant="outline" size="sm" onClick={addLine}>
              <Plus className="mr-2 h-4 w-4" />
              Add line
            </Button>
          )}
          <div className="space-y-2">
            <Label>Notes</Label>
            <Textarea
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              disabled={!isDraft || !canEditDraft}
              rows={3}
            />
          </div>
        </TabsContent>

        <TabsContent value="payments">
          <div className="rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Receipt</TableHead>
                  <TableHead>Date</TableHead>
                  <TableHead>Method</TableHead>
                  <TableHead>Reference</TableHead>
                  <TableHead className="text-right">Amount</TableHead>
                  <TableHead className="text-right">Action</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {invoice.payments?.length ? (
                  invoice.payments.map((p) => (
                    <TableRow key={p.id}>
                      <TableCell className="font-mono text-sm">
                        {p.receipt_number ?? p.payment_number}
                      </TableCell>
                      <TableCell>{formatDate(p.payment_date)}</TableCell>
                      <TableCell className="capitalize">{p.payment_method.replace(/_/g, " ")}</TableCell>
                      <TableCell>{p.reference_no ?? "—"}</TableCell>
                      <TableCell className="text-right tabular-nums font-medium">
                        {formatBdt(p.amount)}
                        {p.is_advance && (
                          <span className="ml-2 text-xs text-muted-foreground">(advance)</span>
                        )}
                      </TableCell>
                      <TableCell className="text-right">
                        {p.reversed_at ? (
                          <span className="text-xs text-muted-foreground">Reversed</span>
                        ) : (
                          <PermissionGate action={ACTION_PERMISSIONS.accounting.receiptReverse}>
                            <Button
                              variant="destructive"
                              size="sm"
                              onClick={() => {
                                setReverseReason("");
                                setReversePayment(p);
                              }}
                            >
                              Reverse
                            </Button>
                          </PermissionGate>
                        )}
                      </TableCell>
                    </TableRow>
                  ))
                ) : (
                  <TableRow>
                    <TableCell colSpan={6} className="text-center text-muted-foreground">
                      No payments recorded
                    </TableCell>
                  </TableRow>
                )}
              </TableBody>
            </Table>
          </div>
        </TabsContent>

        <TabsContent value="pdf">
          <InvoicePdfPreview invoiceId={id} />
        </TabsContent>

        <TabsContent value="actions" className="space-y-4">
          <Card>
            <CardHeader>
              <CardTitle className="text-base">Invoice actions</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-wrap gap-2">
              <PermissionGate action={ACTION_PERMISSIONS.invoice.revision}>
                <Button variant="outline" onClick={() => revisionMutation.mutate()}>
                  Create revision snapshot
                </Button>
              </PermissionGate>
              {invoice.quotation_id && (
                <Button variant="outline" asChild>
                  <Link href={`/sales/quotations/${invoice.quotation_id}`}>View quotation</Link>
                </Button>
              )}
              <Button variant="outline" asChild>
                <Link href="/sales/delivery-challans">Delivery challans</Link>
              </Button>
              <PermissionGate action={ACTION_PERMISSIONS.invoice.cancel}>
                {!["cancelled", "paid"].includes(invoice.status) && (
                  <Button
                    variant="destructive"
                    onClick={() => cancelMutation.mutate()}
                    disabled={cancelMutation.isPending}
                  >
                    <XCircle className="mr-2 h-4 w-4" />
                    Cancel invoice
                  </Button>
                )}
              </PermissionGate>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <PermissionGate action={ACTION_PERMISSIONS.invoice.payment}>
        <PaymentReceiveModal
          invoice={invoice}
          open={paymentOpen}
          onOpenChange={setPaymentOpen}
          onSubmit={async (payload) => {
            await paymentMutation.mutateAsync(payload);
          }}
          loading={paymentMutation.isPending}
        />
      </PermissionGate>

      <Dialog open={emailOpen} onOpenChange={setEmailOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Email invoice</DialogTitle>
          </DialogHeader>
          <div className="space-y-2">
            <Label>Recipient email</Label>
            <Input value={emailTo} onChange={(e) => setEmailTo(e.target.value)} type="email" />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setEmailOpen(false)}>
              Cancel
            </Button>
            <Button
              className="bg-emerald-600 hover:bg-emerald-500"
              onClick={() => emailMutation.mutate()}
              disabled={emailMutation.isPending}
            >
              Send invoice
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog
        open={Boolean(reversePayment)}
        onOpenChange={(open) => {
          if (!open && !reverseReceiptMutation.isPending) {
            setReversePayment(null);
            setReverseReason("");
          }
        }}
      >
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>Reverse receipt</DialogTitle>
          </DialogHeader>
          <div className="space-y-4">
            <p className="text-sm text-muted-foreground">
              This posts a reversal for receipt{" "}
              <span className="font-mono text-foreground">
                {reversePayment?.receipt_number ?? reversePayment?.payment_number}
              </span>
              . The original record remains in the audit trail.
            </p>
            <div className="space-y-2">
              <Label htmlFor="receipt-reverse-reason">Reason *</Label>
              <Textarea
                id="receipt-reverse-reason"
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
              onClick={() => setReversePayment(null)}
              disabled={reverseReceiptMutation.isPending}
            >
              Cancel
            </Button>
            <Button
              variant="destructive"
              disabled={reverseReceiptMutation.isPending || reverseReason.trim().length < 5}
              onClick={() => reverseReceiptMutation.mutate()}
            >
              {reverseReceiptMutation.isPending ? "Reversing…" : "Reverse receipt"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}