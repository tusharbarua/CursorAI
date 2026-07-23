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
import { InvoiceDocumentStatusBadge, InvoicePaymentStatusBadge } from "@/components/invoices/invoice-status-badge";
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { fetchInvoicePdfBlob, openPdfBlob } from "@/lib/invoice-api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { Invoice, InvoiceLine, RecordPaymentPayload, VatPricingMode } from "@/types/invoices";

export default function InvoiceDetailPage() {
  const params = useParams();
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState("details");
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [emailOpen, setEmailOpen] = useState(false);
  const [emailTo, setEmailTo] = useState("");
  const [lines, setLines] = useState<InvoiceLine[]>([]);
  const [notes, setNotes] = useState("");
  const [workOrderReference, setWorkOrderReference] = useState("");
  const [workOrderDate, setWorkOrderDate] = useState("");
  const [vatMode, setVatMode] = useState<string>("exclusive");
  const canEditDraft = useCanPerformAction(ACTION_PERMISSIONS.invoice.update);

  const { data: invoice, isLoading } = useQuery({
    queryKey: ["invoice", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Invoice>>(`/sales/invoices/${id}`);
      return res.data;
    },
  });

  useEffect(() => {
    if (invoice) {
      setLines(invoice.lines ?? []);
      setNotes(invoice.notes ?? "");
      setEmailTo(invoice.customer?.email ?? "");
      setWorkOrderReference(invoice.work_order_reference ?? "");
      setWorkOrderDate(invoice.work_order_date ?? "");
      setVatMode(invoice.vat_pricing_mode ?? (invoice.vat_inclusive ? "inclusive" : invoice.vat_rate > 0 ? "exclusive" : "zero"));
    }
  }, [invoice]);

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ["invoice", id] });
    queryClient.invalidateQueries({ queryKey: ["invoices"] });
    queryClient.invalidateQueries({ queryKey: ["invoices-aging"] });
  };

  const saveMutation = useMutation({
    mutationFn: () =>
      api.put(`/sales/invoices/${id}`, {
        notes,
        work_order_reference: workOrderReference || null,
        work_order_date: workOrderDate || null,
        vat_pricing_mode: vatMode,
        vat_inclusive: vatMode === "inclusive",
        vat_rate: vatMode === "zero" ? 0 : invoice?.vat_rate ?? 15,
        lines: lines.map((l, i) => ({
          ...l,
          line_number: i + 1,
          vat_rate: vatMode === "zero" ? 0 : l.vat_rate ?? invoice?.vat_rate ?? 15,
        })),
      }),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice saved");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Save failed")),
  });

  const postMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/post`),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice posted to AR & accounting");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Post failed")),
  });

  const submitMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/submit`),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice submitted");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Submit failed")),
  });

  const approveMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/approve`),
    onSuccess: () => {
      invalidate();
      toast.success("Invoice approved (no journal yet)");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Approve failed")),
  });

  const paymentMutation = useMutation({
    mutationFn: (payload: RecordPaymentPayload) =>
      api.post(`/sales/invoices/${id}/payments`, payload),
    onSuccess: () => {
      setPaymentOpen(false);
      invalidate();
      toast.success("Payment recorded");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Payment failed")),
  });

  const emailMutation = useMutation({
    mutationFn: () => api.post(`/sales/invoices/${id}/email`, { email: emailTo }),
    onSuccess: () => {
      setEmailOpen(false);
      invalidate();
      toast.success("Invoice emailed");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Email failed")),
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
      {
        description: "",
        quantity: 1,
        unit: "pcs",
        unit_price: 0,
        vat_rate: invoice?.vat_rate ?? 15,
        sort_order: lines.length + 1,
        line_number: lines.length + 1,
      },
    ]);

  const duplicateLine = (idx: number) => {
    const source = lines[idx];
    if (!source) return;
    const copy = {
      ...source,
      id: undefined,
      line_number: lines.length + 1,
      sort_order: lines.length + 1,
    };
    setLines([...lines.slice(0, idx + 1), copy, ...lines.slice(idx + 1)]);
  };

  const moveLine = (idx: number, direction: -1 | 1) => {
    const target = idx + direction;
    if (target < 0 || target >= lines.length) return;
    const next = [...lines];
    const [row] = next.splice(idx, 1);
    next.splice(target, 0, row);
    setLines(next.map((line, i) => ({ ...line, line_number: i + 1, sort_order: i + 1 })));
  };

  if (isLoading || !invoice) {
    return (
      <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
        Loading invoice…
      </div>
    );
  }

  const isDraft = invoice.status === "draft";
  const canPay = !["draft", "cancelled", "paid", "refunded"].includes(invoice.status);

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title={invoice.invoice_number}
        description={`${invoice.customer?.name ?? "Customer"} · Mushak ${invoice.mushak_challan_no ?? "—"}`}
      >
        <div className="flex flex-wrap gap-2">
          <InvoiceDocumentStatusBadge status={invoice.document_status ?? invoice.status} />
          <InvoicePaymentStatusBadge status={invoice.payment_status ?? (invoice.status === "draft" ? "unpaid" : invoice.status)} />
          <PermissionGate action={ACTION_PERMISSIONS.invoice.update}>
            {isDraft && (invoice.document_status ?? "draft") === "draft" && (
              <Button
                variant="outline"
                onClick={() => submitMutation.mutate()}
                disabled={submitMutation.isPending}
              >
                Submit
              </Button>
            )}
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.invoice.post}>
            {(invoice.document_status === "submitted" || invoice.document_status === "draft") && !invoice.posted_at && (
              <Button
                variant="outline"
                onClick={() => approveMutation.mutate()}
                disabled={approveMutation.isPending}
              >
                Approve
              </Button>
            )}
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.invoice.post}>
            {isDraft && (
              <Button
                className="bg-emerald-600 hover:bg-emerald-500"
                onClick={() => postMutation.mutate()}
                disabled={postMutation.isPending}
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

      <div className="grid gap-4 text-sm text-muted-foreground sm:grid-cols-2 lg:grid-cols-4">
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
        {invoice.approved_quotation_reference && (
          <div>
            <span className="font-medium text-foreground">Approved quotation:</span>{" "}
            {invoice.approved_quotation_reference}
            {invoice.approved_quotation_date ? ` · ${formatDate(invoice.approved_quotation_date)}` : ""}
          </div>
        )}
        {invoice.approved_contract_value != null && (
          <div>
            <span className="font-medium text-foreground">Contract value:</span>{" "}
            {formatBdt(invoice.approved_contract_value)}
          </div>
        )}
        {invoice.remaining_billable_at_creation != null && (
          <div>
            <span className="font-medium text-foreground">Remaining at create:</span>{" "}
            {formatBdt(invoice.remaining_billable_at_creation)}
          </div>
        )}
        <div>
          <span className="font-medium text-foreground">VAT mode:</span>{" "}
          <span className="capitalize">{(invoice.vat_pricing_mode ?? "—").replace(/_/g, " ")}</span>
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
          <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div className="space-y-2">
              <Label>Work order reference</Label>
              <Input
                value={workOrderReference}
                onChange={(e) => setWorkOrderReference(e.target.value)}
                disabled={!isDraft || !canEditDraft}
                placeholder="WO-…"
              />
            </div>
            <div className="space-y-2">
              <Label>Work order date</Label>
              <Input
                type="date"
                value={workOrderDate || ""}
                onChange={(e) => setWorkOrderDate(e.target.value)}
                disabled={!isDraft || !canEditDraft}
              />
            </div>
            <div className="space-y-2 sm:col-span-2">
              <Label>VAT pricing mode</Label>
              <Select
                value={vatMode}
                onValueChange={(v) => setVatMode(v as VatPricingMode)}
                disabled={!isDraft || !canEditDraft}
              >
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="exclusive">Exclusive (VAT on top)</SelectItem>
                  <SelectItem value="inclusive">Inclusive (VAT in price)</SelectItem>
                  <SelectItem value="zero">Zero VAT</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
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
                    <TableCell className="text-right">
                      {isDraft && canEditDraft ? (
                        <Input
                          className="ml-auto w-24 text-right"
                          type="number"
                          value={line.quantity}
                          onChange={(e) => {
                            const next = [...lines];
                            next[idx] = { ...line, quantity: Number(e.target.value) };
                            setLines(next);
                          }}
                        />
                      ) : (
                        <span className="tabular-nums">{line.quantity}</span>
                      )}
                    </TableCell>
                    <TableCell>
                      {isDraft && canEditDraft ? (
                        <Input
                          className="w-20"
                          value={line.unit}
                          onChange={(e) => {
                            const next = [...lines];
                            next[idx] = { ...line, unit: e.target.value };
                            setLines(next);
                          }}
                        />
                      ) : (
                        line.unit
                      )}
                    </TableCell>
                    <TableCell className="text-right">
                      {isDraft && canEditDraft ? (
                        <Input
                          className="ml-auto w-28 text-right"
                          type="number"
                          value={line.unit_price}
                          onChange={(e) => {
                            const next = [...lines];
                            next[idx] = { ...line, unit_price: Number(e.target.value) };
                            setLines(next);
                          }}
                        />
                      ) : (
                        <span className="tabular-nums">{formatBdt(line.unit_price)}</span>
                      )}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatBdt(line.vat_amount ?? 0)}
                    </TableCell>
                    <TableCell className="text-right">
                      {isDraft && canEditDraft ? (
                        <Input
                          className="ml-auto w-28 text-right"
                          type="number"
                          value={line.override_line_total ?? line.line_total ?? ""}
                          onChange={(e) => {
                            const raw = e.target.value;
                            const next = [...lines];
                            next[idx] = {
                              ...line,
                              manual_amount_override: true,
                              override_line_total: Number(raw),
                              override_reason: line.override_reason || "Manual line total",
                            };
                            setLines(next);
                          }}
                        />
                      ) : (
                        <span className="tabular-nums font-medium">
                          {formatBdt(line.line_total ?? 0)}
                        </span>
                      )}
                    </TableCell>
                    {isDraft && canEditDraft && (
                      <TableCell>
                        <div className="flex items-center gap-1">
                          <Button variant="ghost" size="icon" onClick={() => moveLine(idx, -1)} title="Move up">
                            ↑
                          </Button>
                          <Button variant="ghost" size="icon" onClick={() => moveLine(idx, 1)} title="Move down">
                            ↓
                          </Button>
                          <Button variant="ghost" size="icon" onClick={() => duplicateLine(idx)} title="Duplicate">
                            <Plus className="h-4 w-4" />
                          </Button>
                          <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => setLines(lines.filter((_, i) => i !== idx))}
                          >
                            <Trash2 className="h-4 w-4 text-red-500" />
                          </Button>
                        </div>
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
                    </TableRow>
                  ))
                ) : (
                  <TableRow>
                    <TableCell colSpan={5} className="text-center text-muted-foreground">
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
    </div>
  );
}