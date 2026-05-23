"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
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
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Customer } from "@/types/crm";
import type { Invoice, InvoiceLine, InvoiceType } from "@/types/invoices";

export default function NewInvoicePage() {
  const router = useRouter();
  const [customerId, setCustomerId] = useState("");
  const [invoiceType, setInvoiceType] = useState<InvoiceType>("standard");
  const [billingMilestone, setBillingMilestone] = useState("");
  const [notes, setNotes] = useState("");
  const [vatInclusive, setVatInclusive] = useState(false);
  const [creating, setCreating] = useState(false);

  const { data: customers } = useQuery({
    queryKey: ["customers-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
  });

  const createInvoice = async () => {
    if (!customerId) {
      toast.error("Select a customer");
      return;
    }
    setCreating(true);
    try {
      const today = new Date().toISOString().slice(0, 10);
      const due = new Date();
      due.setDate(due.getDate() + 30);

      const lines: InvoiceLine[] = [
        {
          description:
            invoiceType === "progress"
              ? "Progress billing — milestone works"
              : invoiceType === "advance"
                ? "Advance payment against solar EPC contract"
                : "Solar PV supply, installation & commissioning",
          quantity: 1,
          unit: invoiceType === "advance" ? "lump" : "system",
          unit_price: 0,
          vat_rate: 15,
          billing_category:
            invoiceType === "progress"
              ? "milestone"
              : invoiceType === "advance"
                ? "installation"
                : "material",
        },
      ];

      const { data: res } = await api.post<ApiSuccessResponse<Invoice>>("/sales/invoices", {
        customer_id: Number(customerId),
        invoice_type: invoiceType,
        billing_milestone: billingMilestone || undefined,
        invoice_date: today,
        due_date: due.toISOString().slice(0, 10),
        payment_type: invoiceType === "advance" ? "advance" : "full",
        vat_rate: 15,
        vat_inclusive: vatInclusive,
        notes: notes || undefined,
        lines,
      });
      toast.success("Invoice created");
      router.push(`/sales/invoices/${res.data.id}`);
    } catch {
      toast.error("Failed to create invoice");
    } finally {
      setCreating(false);
    }
  };

  return (
    <PermissionGuard permission="sales.invoices.create" requireFinancial>
      <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="New invoice"
        description="Manual invoice — standard, progress, advance, or final settlement"
      />
      <Card className="max-w-lg">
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
          </div>

          <div className="space-y-2">
            <Label>Invoice type</Label>
            <Select value={invoiceType} onValueChange={(v) => setInvoiceType(v as InvoiceType)}>
              <SelectTrigger>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="standard">Standard</SelectItem>
                <SelectItem value="progress">Progress billing</SelectItem>
                <SelectItem value="advance">Advance</SelectItem>
                <SelectItem value="final">Final settlement</SelectItem>
              </SelectContent>
            </Select>
          </div>

          {(invoiceType === "progress" || invoiceType === "final") && (
            <div className="space-y-2">
              <Label>Billing milestone</Label>
              <Input
                value={billingMilestone}
                onChange={(e) => setBillingMilestone(e.target.value)}
                placeholder="e.g. 50% installation complete"
              />
            </div>
          )}

          <div className="space-y-2">
            <Label>VAT pricing</Label>
            <Select
              value={vatInclusive ? "inclusive" : "exclusive"}
              onValueChange={(v) => setVatInclusive(v === "inclusive")}
            >
              <SelectTrigger>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="exclusive">VAT exclusive (15% added)</SelectItem>
                <SelectItem value="inclusive">VAT inclusive</SelectItem>
              </SelectContent>
            </Select>
          </div>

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
      </div>
    </PermissionGuard>
  );
}
