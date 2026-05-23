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
import api from "@/lib/api";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Supplier } from "@/types/crm";
import type { PurchaseOrder } from "@/types/procurement";

export default function NewPurchaseOrderPage() {
  const router = useRouter();
  const [supplierId, setSupplierId] = useState("");
  const [warehouseId, setWarehouseId] = useState("");
  const [expectedDelivery, setExpectedDelivery] = useState("");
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
          vat_rate: 15,
          vat_inclusive: false,
          payment_terms_days: 30,
          lines: [
            {
              description: "Solar PV modules / inverter / balance of materials",
              quantity: 1,
              unit: "lot",
              unit_price: 0,
              vat_rate: 15,
              procurement_category: "panel",
            },
          ],
        }
      );
      toast.success("Purchase order created");
      router.push(`/procurement/purchase-orders/${res.data.id}`);
    } catch {
      toast.error("Failed to create PO");
    } finally {
      setCreating(false);
    }
  };

  return (
    <PermissionGuard permission="procurement.purchase-orders.create">
      <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="New purchase order" description="Create a draft PO for supplier approval" />
      <Card className="max-w-lg">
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
          <Button
            className="w-full bg-emerald-600 hover:bg-emerald-500"
            disabled={creating}
            onClick={createPo}
          >
            Create PO
          </Button>
        </CardContent>
      </Card>
      </div>
    </PermissionGuard>
  );
}
