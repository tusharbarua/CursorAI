"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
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
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt, formatDate } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type {
  Product,
  StockAction,
  StockMovement,
  StockMovementPayload,
  Warehouse,
} from "@/types/inventory";

const ACTIONS: { value: StockAction; label: string }[] = [
  { value: "stock_in", label: "Stock in" },
  { value: "stock_out", label: "Stock out" },
  { value: "adjust", label: "Adjust" },
  { value: "opening", label: "Opening balance" },
  { value: "damage", label: "Damage / write-off" },
];

export default function StockMovementsPage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const canRecordMovement = useCanPerformAction(ACTION_PERMISSIONS.inventory.stockMovement);
  const [form, setForm] = useState<StockMovementPayload>({
    action: "stock_in",
    warehouse_id: 0,
    product_id: 0,
    quantity: 0,
    unit_cost: 0,
    notes: "",
    post_accounting: false,
    for_sale: false,
    batch_number: "",
  });

  const { data: warehouses } = useQuery({
    queryKey: ["warehouses-list"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Warehouse>>(
        "/inventory/warehouses",
        { params: { per_page: 100, is_active: true } }
      );
      return res.data;
    },
  });

  const { data: products } = useQuery({
    queryKey: ["products-list"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Product>>(
        "/inventory/products",
        { params: { per_page: 200, is_active: true } }
      );
      return res.data;
    },
  });

  const { data: movements, isLoading } = useQuery({
    queryKey: ["stock-movements", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<StockMovement>>(
        "/inventory/stock-movements",
        { params: { page, per_page: 25 } }
      );
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: StockMovementPayload) => {
      await api.post("/inventory/stock-movements", payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["stock-movements"] });
      queryClient.invalidateQueries({ queryKey: ["inventory-warehouse-summary"] });
      queryClient.invalidateQueries({ queryKey: ["inventory-low-stock"] });
      toast.success("Stock movement recorded");
      setForm((prev) => ({
        ...prev,
        quantity: 0,
        unit_cost: 0,
        notes: "",
        batch_number: "",
      }));
    },
    onError: () => toast.error("Failed to record movement"),
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!form.warehouse_id || !form.product_id || !form.quantity) {
      toast.error("Warehouse, product, and quantity are required");
      return;
    }
    createMutation.mutate({
      ...form,
      warehouse_id: Number(form.warehouse_id),
      product_id: Number(form.product_id),
      quantity: Number(form.quantity),
      unit_cost: form.unit_cost ? Number(form.unit_cost) : undefined,
      batch_number: form.batch_number || undefined,
      notes: form.notes || undefined,
    });
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Stock movements"
        description="Record stock in, out, adjustments, opening balances, and damage"
      />

      <Card>
        <CardHeader>
          <CardTitle className="text-base">New movement</CardTitle>
        </CardHeader>
        <CardContent>
          {!canRecordMovement ? (
            <p className="text-sm text-muted-foreground">
              You do not have permission to record stock movements or adjustments.
            </p>
          ) : (
          <form onSubmit={handleSubmit} className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            <div className="space-y-2">
              <Label>Action</Label>
              <Select
                value={form.action}
                onValueChange={(v) => setForm({ ...form, action: v as StockAction })}
              >
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {ACTIONS.map((a) => (
                    <SelectItem key={a.value} value={a.value}>
                      {a.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-2">
              <Label>Warehouse</Label>
              <Select
                value={form.warehouse_id ? String(form.warehouse_id) : ""}
                onValueChange={(v) => setForm({ ...form, warehouse_id: Number(v) })}
              >
                <SelectTrigger>
                  <SelectValue placeholder="Select warehouse" />
                </SelectTrigger>
                <SelectContent>
                  {warehouses?.map((wh) => (
                    <SelectItem key={wh.id} value={String(wh.id)}>
                      {wh.code} — {wh.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-2">
              <Label>Product</Label>
              <Select
                value={form.product_id ? String(form.product_id) : ""}
                onValueChange={(v) => setForm({ ...form, product_id: Number(v) })}
              >
                <SelectTrigger>
                  <SelectValue placeholder="Select product" />
                </SelectTrigger>
                <SelectContent>
                  {products?.map((p) => (
                    <SelectItem key={p.id} value={String(p.id)}>
                      {p.sku ? `${p.sku} — ` : ""}
                      {p.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-2">
              <Label>Quantity</Label>
              <Input
                type="number"
                step="0.0001"
                value={form.quantity || ""}
                onChange={(e) => setForm({ ...form, quantity: parseFloat(e.target.value) || 0 })}
                required
              />
            </div>

            <div className="space-y-2">
              <Label>Unit cost (BDT)</Label>
              <Input
                type="number"
                step="0.01"
                value={form.unit_cost ?? ""}
                onChange={(e) =>
                  setForm({ ...form, unit_cost: parseFloat(e.target.value) || 0 })
                }
              />
            </div>

            <div className="space-y-2">
              <Label>Batch number</Label>
              <Input
                value={form.batch_number ?? ""}
                onChange={(e) => setForm({ ...form, batch_number: e.target.value })}
              />
            </div>

            <div className="space-y-2 md:col-span-2 lg:col-span-3">
              <Label>Notes</Label>
              <Textarea
                value={form.notes ?? ""}
                onChange={(e) => setForm({ ...form, notes: e.target.value })}
                rows={2}
              />
            </div>

            <div className="flex items-center gap-2">
              <Checkbox
                id="post_accounting"
                checked={form.post_accounting ?? false}
                onCheckedChange={(c) => setForm({ ...form, post_accounting: c === true })}
              />
              <Label htmlFor="post_accounting">Post to accounting</Label>
            </div>

            <div className="flex items-center gap-2">
              <Checkbox
                id="for_sale"
                checked={form.for_sale ?? false}
                onCheckedChange={(c) => setForm({ ...form, for_sale: c === true })}
              />
              <Label htmlFor="for_sale">For sale inventory</Label>
            </div>

            <div className="md:col-span-2 lg:col-span-3">
              <PermissionGate action={ACTION_PERMISSIONS.inventory.stockMovement}>
                <Button
                  type="submit"
                  disabled={createMutation.isPending}
                  className="bg-emerald-600 hover:bg-emerald-500"
                >
                  {createMutation.isPending ? "Saving…" : "Record movement"}
                </Button>
              </PermissionGate>
            </div>
          </form>
          )}
        </CardContent>
      </Card>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>#</TableHead>
              <TableHead>Date</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>Warehouse</TableHead>
              <TableHead>Product</TableHead>
              <TableHead className="text-right">Qty</TableHead>
              <TableHead className="text-right">Cost</TableHead>
              <TableHead>Batch</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  Loading movements…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !movements?.data?.length && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  No movements recorded
                </TableCell>
              </TableRow>
            )}
            {movements?.data?.map((m) => (
              <TableRow key={m.id}>
                <TableCell className="font-mono text-sm">{m.movement_number}</TableCell>
                <TableCell>
                  {m.movement_at ? formatDate(m.movement_at) : formatDate(m.created_at ?? "")}
                </TableCell>
                <TableCell className="capitalize">
                  {m.movement_type.replace(/_/g, " ")}
                </TableCell>
                <TableCell>{m.warehouse?.name ?? m.warehouse_id}</TableCell>
                <TableCell>{m.product?.name ?? m.product_id}</TableCell>
                <TableCell className="text-right tabular-nums">{m.quantity}</TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(m.total_cost)}
                </TableCell>
                <TableCell className="font-mono text-xs">{m.batch_number ?? "—"}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={movements?.meta} page={page} onPageChange={setPage} />
      </div>
    </div>
  );
}
