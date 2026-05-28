"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Pencil } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useMemo, useState } from "react";
import { toast } from "sonner";
import { EntityFormDialog } from "@/components/shared/entity-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { StatusBadge } from "@/components/shared/status-badge";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useCanManageProducts } from "@/hooks/use-can-action";
import { getApiErrorMessage } from "@/lib/api-error";
import api from "@/lib/api";
import { formatBdt } from "@/lib/format";
import {
  buildProductFormFields,
  formValuesToProductPayload,
  productToFormValues,
} from "@/lib/product-form";
import type { ApiSuccessResponse, ChartOfAccount, PaginatedResponse } from "@/types/api";
import type { Supplier } from "@/types/crm";
import type { Product, ProductCategory } from "@/types/inventory";

export default function ProductDetailPage() {
  const params = useParams();
  const id = params.id as string;
  const queryClient = useQueryClient();
  const [editOpen, setEditOpen] = useState(false);
  const canManageProducts = useCanManageProducts();

  const { data: product, isLoading } = useQuery({
    queryKey: ["product", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Product>>(
        `/inventory/products/${id}`
      );
      return res.data;
    },
  });

  const { data: categories } = useQuery({
    queryKey: ["product-categories"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<ProductCategory>>(
        "/inventory/product-categories",
        { params: { per_page: 100 } }
      );
      return res.data;
    },
    enabled: editOpen,
  });

  const { data: suppliers } = useQuery({
    queryKey: ["suppliers", "product-edit"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Supplier>>(
        "/procurement/suppliers",
        { params: { per_page: 100, is_active: true } }
      );
      return res.data;
    },
    enabled: editOpen,
  });

  const { data: inventoryAccounts } = useQuery({
    queryKey: ["chart-of-accounts", "product-edit"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ChartOfAccount[]>>(
        "/accounting/chart-of-accounts"
      );
      return res.data.filter((account) => account.is_active !== false);
    },
    enabled: editOpen,
  });

  const updateMutation = useMutation({
    mutationFn: async (values: Record<string, unknown>) => {
      const payload = formValuesToProductPayload(values);
      await api.put(`/inventory/products/${id}`, payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["product", id] });
      queryClient.invalidateQueries({ queryKey: ["products"] });
      toast.success("Product updated");
      setEditOpen(false);
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to update product")),
  });

  const editFields = useMemo(
    () =>
      buildProductFormFields(
        {
          categories: categories ?? [],
          suppliers: suppliers ?? [],
          inventoryAccounts: inventoryAccounts ?? [],
        },
        { full: true }
      ),
    [categories, suppliers, inventoryAccounts]
  );

  if (isLoading) {
    return (
      <div className="flex flex-1 flex-col gap-6 p-6">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="h-48 w-full" />
      </div>
    );
  }

  if (!product) {
    return (
      <div className="p-6 text-muted-foreground">
        Product not found.{" "}
        <Link href="/inventory/products" className="text-emerald-600 hover:underline">
          Back to list
        </Link>
      </div>
    );
  }

  const specs = product.specifications ?? {};

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex flex-wrap items-start gap-3">
        <Button variant="ghost" size="icon" asChild>
          <Link href="/inventory/products">
            <ArrowLeft className="h-4 w-4" />
          </Link>
        </Button>
        <PageHeader
          title={product.name}
          description={`${product.sku ?? "No SKU"} · ${product.category?.name ?? "Uncategorized"}`}
          className="min-w-0 flex-1 border-0 pb-0"
        >
          <StatusBadge status={product.is_active ? "active" : "inactive"} />
        </PageHeader>
        {canManageProducts && (
          <Button
            variant="outline"
            size="sm"
            className="shrink-0"
            onClick={() => setEditOpen(true)}
          >
            <Pencil className="mr-2 h-4 w-4" />
            Edit product
          </Button>
        )}
      </div>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Pricing
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Standard cost: {formatBdt(product.standard_cost)}</p>
            <p>Selling price: {formatBdt(product.selling_price)}</p>
            <p>VAT rate: {product.vat_rate}%</p>
            <p>Unit: {product.unit ?? "pcs"}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Solar specifications
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Wattage: {product.wattage != null ? `${product.wattage} W` : "—"}</p>
            <p>Capacity: {product.capacity != null ? product.capacity : "—"}</p>
            <p>Voltage: {product.voltage != null ? `${product.voltage} V` : "—"}</p>
            <p>Current: {product.current_rating != null ? `${product.current_rating} A` : "—"}</p>
            <p>Warranty: {product.warranty_months ? `${product.warranty_months} months` : "—"}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Inventory control
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Reorder level: {product.reorder_level}</p>
            <p>Minimum stock: {product.minimum_stock}</p>
            <div className="flex flex-wrap gap-1 pt-1">
              {product.track_serial && <Badge variant="outline">Serial tracking</Badge>}
              {product.track_batch && <Badge variant="outline">Batch tracking</Badge>}
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Identity
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Brand: {product.brand ?? "—"}</p>
            <p>Model: {product.model ?? "—"}</p>
            <p>Barcode: {product.barcode ?? "—"}</p>
            <p>QR code: {product.qr_code ?? "—"}</p>
            <p>Tax category: {product.tax_category ?? "—"}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Links
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Default supplier: {product.default_supplier?.name ?? "—"}</p>
            <p>Inventory account ID: {product.inventory_account_id ?? "—"}</p>
          </CardContent>
        </Card>

        {product.description && (
          <Card className="md:col-span-2">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Description
              </CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              {product.description}
            </CardContent>
          </Card>
        )}

        {Object.keys(specs).length > 0 && (
          <Card className="md:col-span-2 lg:col-span-3">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Extended specifications
              </CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {Object.entries(specs).map(([key, value]) => (
                  <div key={key} className="rounded-md border bg-muted/30 px-3 py-2">
                    <dt className="text-xs font-medium uppercase text-muted-foreground">
                      {key.replace(/_/g, " ")}
                    </dt>
                    <dd className="mt-1 text-sm">{String(value)}</dd>
                  </div>
                ))}
              </dl>
            </CardContent>
          </Card>
        )}
      </div>

      {canManageProducts && (
        <EntityFormDialog
          open={editOpen}
          onOpenChange={setEditOpen}
          title="Edit product"
          fields={editFields}
          initialValues={productToFormValues(product)}
          onSubmit={updateMutation.mutate}
          isSubmitting={updateMutation.isPending}
          submitLabel="Save changes"
          dialogClassName="max-h-[90vh] overflow-y-auto sm:max-w-2xl"
        />
      )}
    </div>
  );
}
