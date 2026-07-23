"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import { PermissionGuard } from "@/components/auth/permission-guard";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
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
import api from "@/lib/api";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api-error";
import { formatBdt } from "@/lib/format";
import {
  defaultVatModeFromQuotation,
  estimateLineGrandTotal,
  unitPriceFromGrandTotal,
} from "@/lib/invoice-billing";
import { useAuthStore } from "@/stores/auth-store";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Customer } from "@/types/crm";
import type {
  BillableQuotationOption,
  CustomerBillingOverview,
  Invoice,
  InvoiceBillingType,
  InvoiceLine,
  VatPricingMode,
} from "@/types/invoices";

export default function NewInvoicePage() {
  const router = useRouter();
  const user = useAuthStore((s) => s.user);
  const canAdhoc = Boolean(
    user?.roles?.includes("super-admin") || user?.roles?.includes("accounts"),
  );
  const [customerId, setCustomerId] = useState("");
  const [quotationId, setQuotationId] = useState("");
  const [billingType, setBillingType] = useState<InvoiceBillingType>("full");
  const [vatMode, setVatMode] = useState<VatPricingMode>("zero");
  const [vatModeOverrideReason, setVatModeOverrideReason] = useState("");
  const [overInvoiceOverrideReason, setOverInvoiceOverrideReason] = useState("");
  const [workOrderReference, setWorkOrderReference] = useState("");
  const [workOrderDate, setWorkOrderDate] = useState("");
  const [notes, setNotes] = useState("");
  const [lines, setLines] = useState<InvoiceLine[]>([]);
  const [creating, setCreating] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const { data: customers } = useQuery({
    queryKey: ["customers-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
  });

  const { data: billableQuotations } = useQuery({
    queryKey: ["billable-quotations", customerId],
    enabled: Boolean(customerId) && billingType !== "adhoc",
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<BillableQuotationOption[]>>(
        "/sales/invoices/billable-quotations",
        { params: { customer_id: Number(customerId) } },
      );
      return data.data;
    },
  });

  const { data: customerBilling } = useQuery({
    queryKey: ["customer-billing-summary", customerId],
    enabled: Boolean(customerId),
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<CustomerBillingOverview>>(
        `/sales/customers/${customerId}/billing-summary`,
      );
      return data.data;
    },
  });

  const selectedQuotation = useMemo(
    () => billableQuotations?.find((q) => String(q.quotation_id) === quotationId),
    [billableQuotations, quotationId],
  );

  useEffect(() => {
    setQuotationId("");
    setLines([]);
  }, [customerId]);

  useEffect(() => {
    if (!selectedQuotation) {
      setLines([]);
      return;
    }

    const defaultMode = defaultVatModeFromQuotation(selectedQuotation);
    setVatMode(defaultMode);
    const vatRate = defaultMode === "zero" ? 0 : selectedQuotation.vat_rate;
    const unitPrice = unitPriceFromGrandTotal(
      selectedQuotation.remaining_billable,
      defaultMode,
      vatRate,
    );

    setLines([
      {
        description:
          [selectedQuotation.project_name, selectedQuotation.title, selectedQuotation.capacity_kw ? `${selectedQuotation.capacity_kw} kW` : null]
            .filter(Boolean)
            .join(" — ") || selectedQuotation.quotation_number,
        quantity: 1,
        unit: "Job",
        unit_price: unitPrice,
        vat_rate: vatRate,
        billing_category: "milestone",
      },
    ]);
  }, [selectedQuotation, billingType]);

  useEffect(() => {
    if (!selectedQuotation) return;
    const vatRate = vatMode === "zero" ? 0 : selectedQuotation.vat_rate;
    setLines((prev) =>
      prev.map((line) => ({
        ...line,
        vat_rate: vatRate,
        // Keep commercial remaining as the intended grand total when VAT mode flips.
        unit_price: unitPriceFromGrandTotal(selectedQuotation.remaining_billable, vatMode, vatRate),
      })),
    );
    // eslint-disable-next-line react-hooks/exhaustive-deps -- reprice only when VAT mode changes
  }, [vatMode]);

  const currentTotal = useMemo(() => {
    return lines.reduce((sum, line) => {
      if (line.manual_amount_override && line.override_line_total != null) {
        return sum + Number(line.override_line_total);
      }
      const qty = Number(line.quantity || 0);
      const rate = Number(line.unit_price || 0);
      const disc = Number(line.discount_amount || 0);
      const base = Math.max(0, qty * rate - disc);
      return sum + estimateLineGrandTotal(base, vatMode, Number(line.vat_rate || 0));
    }, 0);
  }, [lines, vatMode]);

  const remainingAfter = selectedQuotation
    ? Math.max(0, selectedQuotation.remaining_billable - currentTotal)
    : null;

  const createInvoice = async () => {
    setFieldErrors({});
    if (!customerId) {
      toast.error("Select a customer");
      return;
    }
    if (billingType !== "adhoc" && !quotationId) {
      toast.error("Select an approved quotation for this customer.");
      return;
    }
    if (selectedQuotation && vatMode !== defaultVatModeFromQuotation(selectedQuotation)) {
      if (!vatModeOverrideReason.trim()) {
        toast.error("Provide a reason when changing VAT treatment from the approved quotation.");
        return;
      }
    }

    setCreating(true);
    try {
      const today = new Date().toISOString().slice(0, 10);
      const due = new Date();
      due.setDate(due.getDate() + 30);

      const payload: Record<string, unknown> = {
        customer_id: Number(customerId),
        invoice_billing_type: billingType,
        invoice_date: today,
        due_date: due.toISOString().slice(0, 10),
        payment_type: billingType === "partial" ? "partial" : "full",
        vat_pricing_mode: vatMode,
        vat_rate: vatMode === "zero" ? 0 : selectedQuotation?.vat_rate ?? 15,
        vat_inclusive: vatMode === "inclusive",
        notes: notes || undefined,
        work_order_reference: workOrderReference || undefined,
        work_order_date: workOrderDate || undefined,
        vat_mode_override_reason: vatModeOverrideReason || undefined,
        over_invoice_override_reason: overInvoiceOverrideReason || undefined,
        lines:
          billingType === "detailed"
            ? undefined
            : lines.map((line, index) => ({
                ...line,
                line_number: index + 1,
                vat_rate: vatMode === "zero" ? 0 : line.vat_rate,
              })),
      };

      if (billingType !== "adhoc") {
        payload.quotation_id = Number(quotationId);
        payload.project_id = selectedQuotation?.project_id ?? undefined;
      }

      if (billingType === "detailed") {
        payload.lines = undefined;
      }

      const { data: res } = await api.post<ApiSuccessResponse<Invoice>>("/sales/invoices", payload);
      toast.success("Invoice created");
      router.push(`/sales/invoices/${res.data.id}`);
    } catch (error) {
      const fields = getApiFieldErrors(error);
      setFieldErrors(fields);
      toast.error(getApiErrorMessage(error, "Invoice could not be created"));
    } finally {
      setCreating(false);
    }
  };

  const selectedCustomer = customers?.find((c) => String(c.id) === customerId);

  return (
    <PermissionGuard permission="sales.invoices.create" requireFinancial>
      <div className="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
          title="New invoice"
          description="Select customer, then approved quotation/project. Defaults to a lump-sum line from remaining billable value."
        />

        <div className="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
          <Card>
            <CardHeader>
              <CardTitle>Invoice details</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="space-y-2">
                <Label>Customer *</Label>
                <Select value={customerId} onValueChange={setCustomerId}>
                  <SelectTrigger>
                    <SelectValue placeholder="Select customer" />
                  </SelectTrigger>
                  <SelectContent>
                    {customers?.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>
                        {c.code} — {c.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {selectedCustomer && (
                  <div className="space-y-1 rounded-md border bg-muted/30 p-3 text-xs text-muted-foreground">
                    <p className="font-medium text-foreground">{selectedCustomer.name}</p>
                    {selectedCustomer.contact_person && <p>Contact: {selectedCustomer.contact_person}</p>}
                    {selectedCustomer.phone && <p>Phone: {selectedCustomer.phone}</p>}
                    {selectedCustomer.billing_address && <p>Billing: {selectedCustomer.billing_address}</p>}
                    {selectedCustomer.site_address && <p>Office/site: {selectedCustomer.site_address}</p>}
                    {selectedCustomer.bin_number && <p>BIN: {selectedCustomer.bin_number}</p>}
                    <p>Payment terms: {selectedCustomer.payment_terms_days ?? 0} days</p>
                    <p>
                      Posted AR: {formatBdt(customerBilling?.accounting.accounts_receivable ?? 0)} · Advance:{" "}
                      {formatBdt(customerBilling?.accounting.customer_advance ?? 0)}
                    </p>
                  </div>
                )}
              </div>

              <div className="space-y-2">
                <Label>Invoice type</Label>
                <Select
                  value={billingType}
                  onValueChange={(v) => {
                    const next = v as InvoiceBillingType;
                    if (next === "adhoc" && !canAdhoc) {
                      toast.error("Ad-hoc invoices are restricted to Accounts and Super Admin.");
                      return;
                    }
                    setBillingType(next);
                  }}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="full">Full / Lump-Sum Invoice</SelectItem>
                    <SelectItem value="partial">Partial / Progress Invoice</SelectItem>
                    <SelectItem value="final">Final Invoice</SelectItem>
                    <SelectItem value="detailed">Import Detailed Quotation Lines</SelectItem>
                    {canAdhoc && (
                      <SelectItem value="adhoc">Ad-hoc Invoice (Accounts / Super Admin)</SelectItem>
                    )}
                  </SelectContent>
                </Select>
              </div>

              {billingType !== "adhoc" && (
                <div className="space-y-2">
                  <Label>Approved Quotation / Project *</Label>
                  <Select
                    value={quotationId}
                    onValueChange={setQuotationId}
                    disabled={!customerId}
                  >
                    <SelectTrigger>
                      <SelectValue placeholder={customerId ? "Select approved quotation" : "Select customer first"} />
                    </SelectTrigger>
                    <SelectContent>
                      {billableQuotations?.map((q) => (
                        <SelectItem key={q.quotation_id} value={String(q.quotation_id)}>
                          {q.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  {fieldErrors.quotation_id && (
                    <p className="text-sm text-destructive">{fieldErrors.quotation_id}</p>
                  )}
                </div>
              )}

              <div className="space-y-2">
                <Label>VAT pricing</Label>
                <Select value={vatMode} onValueChange={(v) => setVatMode(v as VatPricingMode)}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="exclusive">VAT Exclusive</SelectItem>
                    <SelectItem value="inclusive">VAT Inclusive</SelectItem>
                    <SelectItem value="zero">Zero VAT</SelectItem>
                  </SelectContent>
                </Select>
                {selectedQuotation && (
                  <Textarea
                    value={vatModeOverrideReason}
                    onChange={(e) => setVatModeOverrideReason(e.target.value)}
                    placeholder="Reason if VAT treatment differs from approved quotation"
                    rows={2}
                  />
                )}
              </div>

              <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-2">
                  <Label>Work Order Reference</Label>
                  <Input value={workOrderReference} onChange={(e) => setWorkOrderReference(e.target.value)} />
                </div>
                <div className="space-y-2">
                  <Label>Work Order Date</Label>
                  <Input type="date" value={workOrderDate} onChange={(e) => setWorkOrderDate(e.target.value)} />
                  {fieldErrors.work_order_date && (
                    <p className="text-sm text-destructive">{fieldErrors.work_order_date}</p>
                  )}
                </div>
              </div>

              {billingType !== "detailed" && (
                <div className="space-y-2">
                  <Label>Invoice line</Label>
                  {lines.map((line, index) => (
                    <div key={index} className="grid gap-2 rounded-md border p-3 sm:grid-cols-4">
                      <Input
                        className="sm:col-span-4"
                        value={line.description}
                        onChange={(e) => {
                          const next = [...lines];
                          next[index] = { ...line, description: e.target.value };
                          setLines(next);
                        }}
                        placeholder="Description"
                      />
                      <Input
                        type="number"
                        value={line.quantity}
                        onChange={(e) => {
                          const next = [...lines];
                          next[index] = { ...line, quantity: Number(e.target.value) };
                          setLines(next);
                        }}
                        placeholder="Qty"
                      />
                      <Input
                        value={line.unit}
                        onChange={(e) => {
                          const next = [...lines];
                          next[index] = { ...line, unit: e.target.value };
                          setLines(next);
                        }}
                        placeholder="Unit"
                      />
                      <Input
                        type="number"
                        value={line.unit_price}
                        onChange={(e) => {
                          const next = [...lines];
                          next[index] = { ...line, unit_price: Number(e.target.value) };
                          setLines(next);
                        }}
                        placeholder="Rate"
                      />
                      <Input
                        type="number"
                        value={line.vat_rate ?? 0}
                        disabled={vatMode === "zero"}
                        onChange={(e) => {
                          const next = [...lines];
                          next[index] = { ...line, vat_rate: Number(e.target.value) };
                          setLines(next);
                        }}
                        placeholder="VAT %"
                      />
                      <Input
                        type="number"
                        className="sm:col-span-2"
                        value={line.override_line_total ?? ""}
                        onChange={(e) => {
                          const raw = e.target.value;
                          const next = [...lines];
                          if (raw === "") {
                            next[index] = {
                              ...line,
                              manual_amount_override: false,
                              override_line_total: undefined,
                              override_reason: undefined,
                            };
                          } else {
                            next[index] = {
                              ...line,
                              manual_amount_override: true,
                              override_line_total: Number(raw),
                              override_reason: line.override_reason || "Manual line total",
                            };
                          }
                          setLines(next);
                        }}
                        placeholder="Override total (optional)"
                      />
                      {line.manual_amount_override && (
                        <Input
                          className="sm:col-span-2"
                          value={line.override_reason ?? ""}
                          onChange={(e) => {
                            const next = [...lines];
                            next[index] = { ...line, override_reason: e.target.value };
                            setLines(next);
                          }}
                          placeholder="Override reason"
                        />
                      )}
                    </div>
                  ))}
                </div>
              )}

              {selectedQuotation && remainingAfter != null && remainingAfter < -0.0001 && canAdhoc && (
                <div className="space-y-2">
                  <Label>Over-invoice override reason</Label>
                  <Textarea
                    value={overInvoiceOverrideReason}
                    onChange={(e) => setOverInvoiceOverrideReason(e.target.value)}
                    placeholder="Required if this invoice exceeds remaining billable value"
                    rows={2}
                  />
                </div>
              )}

              <div className="space-y-2">
                <Label>Notes</Label>
                <Textarea value={notes} onChange={(e) => setNotes(e.target.value)} rows={2} />
              </div>

              <Button
                className="w-full bg-emerald-600 hover:bg-emerald-500"
                disabled={creating}
                onClick={createInvoice}
              >
                Create invoice
              </Button>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>Financial summary</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
              <SummaryRow label="Approved contract" value={selectedQuotation?.contract_value} />
              <SummaryRow label="Previously posted invoices" value={selectedQuotation?.posted_invoiced} />
              <SummaryRow label="Draft / unposted invoices" value={selectedQuotation?.draft_invoiced} />
              <SummaryRow label="Current invoice (estimate)" value={currentTotal} />
              <SummaryRow label="VAT mode" valueLabel={vatMode} />
              <SummaryRow label="Remaining after this invoice" value={remainingAfter ?? undefined} />
              <hr />
              <p className="text-xs font-medium text-muted-foreground">Customer accounting</p>
              <SummaryRow label="Accounts Receivable" value={customerBilling?.accounting.accounts_receivable} />
              <SummaryRow label="Amount received" value={customerBilling?.accounting.amount_received} />
              <SummaryRow label="Customer advance" value={customerBilling?.accounting.customer_advance} />
              <SummaryRow label="Credit notes" value={customerBilling?.accounting.credit_notes} />
              <p className="text-xs text-muted-foreground">
                Approved contract value is commercial backlog, not Accounts Receivable.
              </p>
            </CardContent>
          </Card>
        </div>
      </div>
    </PermissionGuard>
  );
}

function SummaryRow({
  label,
  value,
  valueLabel,
}: {
  label: string;
  value?: number | null;
  valueLabel?: string;
}) {
  return (
    <div className="flex items-center justify-between gap-3">
      <span className="text-muted-foreground">{label}</span>
      <span className="font-medium tabular-nums">
        {valueLabel ?? (value == null ? "—" : formatBdt(value))}
      </span>
    </div>
  );
}
