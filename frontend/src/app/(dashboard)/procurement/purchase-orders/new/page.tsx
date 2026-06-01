"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PoLineBuilder } from "@/components/procurement/po-line-builder";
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
import { getApiErrorMessage } from "@/lib/api-error";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Supplier } from "@/types/crm";
import type { PurchaseOrder, PurchaseOrderLine } from "@/types/procurement";

export default function NewPurchaseOrderPage() {
  const router = useRouter();
  const [supplierId, setSupplierId] = useState("");
  const [warehouseId, setWarehouseId] = useState("");
  const [expectedDelivery, setExpectedDelivery] = useState("");
  const [deliveryAddress, setDeliveryAddress] = useState("");
  const [paymentTerms, setPaymentTerms] = useState("");
  const [lines, setLines] = useState<PurchaseOrderLine[]>([]);
  const [creating, setCreating] = useState(false);

  const { data: suppliers } = useQuery({
    queryKey: ["suppliers-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Supplier>>("/procurement/suppliers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
  });

  const { data: warehouses } = useQuery({
    queryKey: ["warehouses-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<{ id: number; name: string; code: string }>>(
        "/inventory/warehouses",
        { params: { per_page: 50 } }
      );
      return data.data;
    },
  });

  const createPo = async () => {
    if (!supplierId) {
      toast.error("Select a supplier");
      return;
    }
    if (lines.length === 0) {
      toast.error("Add at least one line item");
      return;
    }
    if (lines.some((l) => !l.description?.trim())) {
      toast.error("Each line must have a product name / description");
      return;
    }

    setCreating(true);
    try {
      const today = new Date().toISOString().slice(0, 10);
      const { data: res } = await api.post<ApiSuccessResponse<PurchaseOrder>>(
        "/procurement/purchase-orders",
        {
          supplier_id: Number(supplierId),
          warehouse_id: warehouseId ? Number(warehouseId) : undefined,
          order_date: today,
          expected_delivery_date: expectedDelivery || undefined,
          delivery_address: deliveryAddress || undefined,
          payment_terms: paymentTerms || undefined,
          vat_rate: 0,
          vat_inclusive: false,
          lines: lines.map((l, i) => ({
            product_id: l.product_id ?? null,
            description: l.description,
            quantity: l.quantity,
            unit: l.unit || "pcs",
            unit_price: l.unit_price,
            line_number: i + 1,
          })),
        }
      );
      toast.success(`Purchase order ${res.data.po_number} created`);
      router.push(`/procurement/purchase-orders/${res.data.id}`);
    } catch (err) {
      toast.error(getApiErrorMessage(err, "Failed to create PO"));
    } finally {
      setCreating(false);
    }
  };

  return (
    <PermissionGate permission="procurement.purchase-orders.create">
      <div className="flex flex-1 flex-col gap-6 p-6">
        <PageHeader title="New purchase order" description="Create a draft PO with itemized products" />

        <div className="grid gap-6 lg:grid-cols-3">
          <Card className="lg:col-span-1">
            <CardHeader>
              <CardTitle>PO details</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="space-y-2">
                <Label>Supplier *</Label>
                <Select value={supplierId} onValueChange={setSupplierId}>
                  <SelectTrigger>
                    <SelectValue placeholder="Select supplier" />
                  </SelectTrigger>
                  <SelectContent>
                    {suppliers?.map((s) => (
                      <SelectItem key={s.id} value={String(s.id)}>
                        {s.code} — {s.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Receiving warehouse</Label>
                <Select value={warehouseId} onValueChange={setWarehouseId}>
                  <SelectTrigger>
                    <SelectValue placeholder="Select warehouse" />
                  </SelectTrigger>
                  <SelectContent>
                    {warehouses?.map((w) => (
                      <SelectItem key={w.id} value={String(w.id)}>
                        {w.code} — {w.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Expected delivery date</Label>
                <Input type="date" value={expectedDelivery} onChange={(e) => setExpectedDelivery(e.target.value)} />
              </div>
              <div className="space-y-2">
                <Label>Delivery address</Label>
                <Textarea
                  value={deliveryAddress}
                  onChange={(e) => setDeliveryAddress(e.target.value)}
                  rows={2}
                  placeholder="Site or warehouse delivery address"
                />
              </div>
              <div className="space-y-2">
                <Label>Payment terms &amp; conditions</Label>
                <Textarea
                  value={paymentTerms}
                  onChange={(e) => setPaymentTerms(e.target.value)}
                  rows={4}
                  placeholder="e.g. 100% Advance / 50% Advance, 50% Before Delivery"
                />
              </div>
            </CardContent>
          </Card>

          <Card className="lg:col-span-2">
            <CardHeader>
              <CardTitle>Line items</CardTitle>
            </CardHeader>
            <CardContent>
              <PoLineBuilder lines={lines} onChange={setLines} />
            </CardContent>
          </Card>
        </div>

        <Button
          className="w-fit bg-emerald-600 hover:bg-emerald-500"
          disabled={creating}
          onClick={createPo}
        >
          Create purchase order
        </Button>
      </div>
    </PermissionGate>
  );
}
