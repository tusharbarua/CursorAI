"use client";

import { useEffect, useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { Plus, Save, Trash2 } from "lucide-react";
import { toast } from "sonner";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PermissionGate } from "@/components/auth/permission-gate";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { getApiErrorMessage } from "@/lib/api-error";
import { formatBdt } from "@/lib/format";
import { useCanApproveProjectStage } from "@/lib/project-workflow-access";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Product } from "@/types/inventory";
import type { ProjectBom, ProjectBomItem } from "@/types/projects";

type DraftBomItem = {
  key: string;
  product_id?: number | null;
  description: string;
  required_quantity: number;
  unit: string;
  remarks?: string | null;
};

function toDraftItem(item: ProjectBomItem, index: number): DraftBomItem {
  return {
    key: `existing-${item.id ?? index}`,
    product_id: item.product_id,
    description: item.description,
    required_quantity: item.required_quantity,
    unit: item.unit || "pcs",
    remarks: item.remarks ?? "",
  };
}

function newManualItem(): DraftBomItem {
  return {
    key: `manual-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
    description: "",
    required_quantity: 1,
    unit: "pcs",
    remarks: "",
  };
}

function newProductItem(product: Product): DraftBomItem {
  return {
    key: `product-${product.id}-${Date.now()}`,
    product_id: product.id,
    description: product.name,
    required_quantity: 1,
    unit: product.unit ?? "pcs",
    remarks: "",
  };
}

export function ProjectBomManager({
  projectId,
  boms,
}: {
  projectId: number;
  boms: ProjectBom[];
}) {
  const queryClient = useQueryClient();
  const canApprove = useCanApproveProjectStage();
  const bom = boms[0];
  const editable = bom ? ["draft", "rejected"].includes(bom.status) : false;
  const returnTo = `/projects/${projectId}?tab=bom`;

  const [items, setItems] = useState<DraftBomItem[]>([]);
  const [dirty, setDirty] = useState(false);

  useEffect(() => {
    setItems((bom?.line_items ?? []).map(toDraftItem));
    setDirty(false);
  }, [bom?.id, bom?.status, bom?.line_items]);

  const { data: products } = useQuery({
    queryKey: ["products", "bom-picker"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Product>>("/inventory/products", {
        params: { per_page: 200, is_active: true },
      });
      return res.data;
    },
    enabled: editable,
  });

  const productOptions = useMemo(() => products ?? [], [products]);

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ["project", projectId] });
  };

  const saveMutation = useMutation({
    mutationFn: () =>
      api.put(`/projects/${projectId}/boms/${bom!.id}/items`, {
        items: items.map((item) => ({
          product_id: item.product_id ?? null,
          description: item.description.trim(),
          required_quantity: item.required_quantity,
          unit: item.unit.trim() || "pcs",
          remarks: item.remarks?.trim() || null,
        })),
      }),
    onSuccess: () => {
      invalidate();
      setDirty(false);
      toast.success("BOM saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not save BOM")),
  });

  const submitMutation = useMutation({
    mutationFn: () => api.post(`/projects/${projectId}/boms/${bom!.id}/submit`),
    onSuccess: () => {
      invalidate();
      toast.success("BOM submitted");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not submit BOM")),
  });

  const approveMutation = useMutation({
    mutationFn: () => api.post(`/projects/${projectId}/boms/${bom!.id}/approve`),
    onSuccess: () => {
      invalidate();
      toast.success("BOM approved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not approve BOM")),
  });

  const reopenMutation = useMutation({
    mutationFn: () => api.post(`/projects/${projectId}/boms/${bom!.id}/reopen`),
    onSuccess: () => {
      invalidate();
      toast.success("BOM reopened for editing");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not reopen BOM")),
  });

  const updateItem = (key: string, patch: Partial<DraftBomItem>) => {
    setItems((prev) => prev.map((item) => (item.key === key ? { ...item, ...patch } : item)));
    setDirty(true);
  };

  const removeItem = (key: string) => {
    setItems((prev) => prev.filter((item) => item.key !== key));
    setDirty(true);
  };

  const addManualItem = () => {
    setItems((prev) => [...prev, newManualItem()]);
    setDirty(true);
  };

  const addProductItem = () => {
    const first = productOptions[0];
    if (!first) {
      toast.error("No active products available.");
      return;
    }
    setItems((prev) => [...prev, newProductItem(first)]);
    setDirty(true);
  };

  const handleSave = () => {
    if (items.some((item) => !item.description.trim())) {
      toast.error("Every BOM line needs an item name.");
      return;
    }
    saveMutation.mutate();
  };

  if (!bom) {
    return <p className="text-sm text-muted-foreground">No BOM generated yet.</p>;
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <span className="font-mono">BOM v{bom.version}</span>
        <Badge variant="outline" className="capitalize">{bom.status}</Badge>
        <span>Est. {formatBdt(bom.estimated_cost)}</span>
        {editable && (
          <>
            <Button size="sm" variant="outline" onClick={addManualItem}>
              <Plus className="mr-2 h-4 w-4" />
              Add Manual Item
            </Button>
            <Button size="sm" variant="outline" onClick={addProductItem}>
              <Plus className="mr-2 h-4 w-4" />
              Add Product
            </Button>
            <Button
              size="sm"
              className="bg-emerald-600 hover:bg-emerald-500"
              disabled={saveMutation.isPending || !dirty}
              onClick={handleSave}
            >
              <Save className="mr-2 h-4 w-4" />
              Save changes
            </Button>
          </>
        )}
        {editable && bom.status === "draft" && (
          <Button
            size="sm"
            variant="outline"
            disabled={submitMutation.isPending || dirty}
            onClick={() => submitMutation.mutate()}
          >
            Submit BOM
          </Button>
        )}
        {bom.status === "submitted" && (
          <PermissionGate action={ACTION_PERMISSIONS.project.bomApprove}>
            <Button
              size="sm"
              className="bg-emerald-600 hover:bg-emerald-500"
              disabled={approveMutation.isPending}
              onClick={() => approveMutation.mutate()}
            >
              Approve BOM
            </Button>
          </PermissionGate>
        )}
        {!editable && ["submitted", "approved", "finalized"].includes(bom.status) && canApprove && (
          <Button
            size="sm"
            variant="outline"
            disabled={reopenMutation.isPending}
            onClick={() => reopenMutation.mutate()}
          >
            Reopen for editing
          </Button>
        )}
        {["approved", "finalized"].includes(bom.status) && (
          <PermissionGate action={ACTION_PERMISSIONS.project.bomCosting}>
            <Button size="sm" variant="outline" asChild>
              <Link href={`/projects/${projectId}?tab=financials`}>Manage costing</Link>
            </Button>
          </PermissionGate>
        )}
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12">SN</TableHead>
              <TableHead>Item</TableHead>
              <TableHead className="text-right w-28">Qty</TableHead>
              <TableHead className="w-24">Unit</TableHead>
              <TableHead>Remarks</TableHead>
              {!editable && (
                <>
                  <TableHead className="text-right">Reserved</TableHead>
                  <TableHead className="text-right">Delivered</TableHead>
                  <TableHead className="text-right">Installed</TableHead>
                </>
              )}
              {editable && <TableHead className="w-12" />}
            </TableRow>
          </TableHeader>
          <TableBody>
            {items.length === 0 ? (
              <TableRow>
                <TableCell colSpan={editable ? 6 : 8} className="text-center text-muted-foreground">
                  No BOM lines yet. Add a manual item or product.
                </TableCell>
              </TableRow>
            ) : (
              items.map((item, index) => (
                <TableRow key={item.key}>
                  <TableCell>{index + 1}</TableCell>
                  <TableCell>
                    {editable ? (
                      item.product_id ? (
                        <div className="space-y-2">
                          <Select
                            value={String(item.product_id)}
                            onValueChange={(value) => {
                              const product = productOptions.find((p) => String(p.id) === value);
                              if (!product) return;
                              updateItem(item.key, {
                                product_id: product.id,
                                description: product.name,
                                unit: product.unit ?? item.unit,
                              });
                            }}
                          >
                            <SelectTrigger>
                              <SelectValue placeholder="Select product" />
                            </SelectTrigger>
                            <SelectContent>
                              {productOptions.map((product) => (
                                <SelectItem key={product.id} value={String(product.id)}>
                                  {product.name}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                          <Input
                            value={item.description}
                            onChange={(e) => updateItem(item.key, { description: e.target.value })}
                            placeholder="Item name"
                          />
                        </div>
                      ) : (
                        <Input
                          value={item.description}
                          onChange={(e) => updateItem(item.key, { description: e.target.value })}
                          placeholder="Item name"
                        />
                      )
                    ) : (
                      <>
                        <div>{item.description}</div>
                        {item.product_id && (
                          <Link
                            href={`/inventory/products/${item.product_id}?returnTo=${encodeURIComponent(returnTo)}`}
                            className="text-xs text-emerald-600 hover:underline"
                          >
                            View product
                          </Link>
                        )}
                      </>
                    )}
                  </TableCell>
                  <TableCell className="text-right">
                    {editable ? (
                      <Input
                        type="number"
                        min="0"
                        step="any"
                        className="text-right"
                        value={item.required_quantity}
                        onChange={(e) =>
                          updateItem(item.key, { required_quantity: Number(e.target.value) || 0 })
                        }
                      />
                    ) : (
                      <span className="tabular-nums">{item.required_quantity}</span>
                    )}
                  </TableCell>
                  <TableCell>
                    {editable ? (
                      <Input
                        value={item.unit}
                        onChange={(e) => updateItem(item.key, { unit: e.target.value })}
                      />
                    ) : (
                      item.unit
                    )}
                  </TableCell>
                  <TableCell>
                    {editable ? (
                      <Input
                        value={item.remarks ?? ""}
                        onChange={(e) => updateItem(item.key, { remarks: e.target.value })}
                        placeholder="Remarks"
                      />
                    ) : (
                      <span className="max-w-xs truncate text-muted-foreground">{item.remarks ?? "—"}</span>
                    )}
                  </TableCell>
                  {!editable && (
                    <>
                      <TableCell className="text-right tabular-nums">
                        {(bom.line_items ?? [])[index]?.reserved_quantity ?? 0}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {(bom.line_items ?? [])[index]?.delivered_quantity ?? 0}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">
                        {(bom.line_items ?? [])[index]?.installed_quantity ?? 0}
                      </TableCell>
                    </>
                  )}
                  {editable && (
                    <TableCell>
                      <Button
                        size="icon"
                        variant="ghost"
                        className="text-destructive"
                        onClick={() => removeItem(item.key)}
                      >
                        <Trash2 className="h-4 w-4" />
                      </Button>
                    </TableCell>
                  )}
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>
    </div>
  );
}
