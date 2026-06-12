"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Pencil, Trash2 } from "lucide-react";
import Link from "next/link";
import { useParams, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { ProductFormDialog } from "@/components/inventory/product-form-dialog";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { StatusBadge } from "@/components/shared/status-badge";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useCanManageProducts, useCanViewProductCost } from "@/hooks/use-can-action";
import { getApiErrorMessage } from "@/lib/api-error";
import api from "@/lib/api";
import {
  batteryFormValuesToProductPayload,
  BATTERY_QUOTATION_UNIT,
  BATTERY_SPEC_KEYS,
  BATTERY_SPEC_LABELS,
  formatBatterySpecValue,
  isBatteryCategory,
} from "@/lib/battery-product-form";
import {
  cableFormValuesToProductPayload,
  isCableCategory,
} from "@/lib/cable-product-form";
import {
  formatInverterSpecValue,
  INVERTER_SPEC_KEYS,
  INVERTER_SPEC_LABELS,
  INVERTER_SUMMARY_KEYS,
  inverterFormValuesToProductPayload,
  isInverterCategory,
  mergeLegacyInverterSpecs,
} from "@/lib/inverter-product-form";
import {
  formatPanelSpecValue,
  formatPanelWattage,
  isPanelCategory,
  mergeLegacyPanelSpecs,
  PANEL_SPEC_KEYS,
  PANEL_SPEC_LABELS,
  panelFormValuesToProductPayload,
} from "@/lib/solar-panel-product-form";
import { formatBdt } from "@/lib/format";
import { formValuesToProductPayload } from "@/lib/product-form";
import type { ApiSuccessResponse, ChartOfAccount, PaginatedResponse } from "@/types/api";
import type { Supplier } from "@/types/crm";
import type { Product, ProductCategory } from "@/types/inventory";

const CABLE_SPEC_LABELS: Record<string, string> = {
  cable_category: "Cable category",
  voltage_v: "Voltage",
  cross_section_mm2: "Cross section",
  ampere_rating_a: "Ampere rating (@30°C)",
  cable_type: "Cable type",
  manufacturer: "Manufacturer",
};

function formatCableSpecValue(key: string, value: unknown): string {
  if (value == null || value === "") return "—";
  if (key === "voltage_v") return `${value} V`;
  if (key === "cross_section_mm2") return `${value} mm²`;
  if (key === "ampere_rating_a") return `${value} A`;
  return String(value);
}

function pricingMethodLabel(method?: string | null): string {
  if (method === "per_watt") return "Per watt (BDT/Wp)";
  if (method === "per_meter") return "Per meter (BDT/m)";
  return "Fixed quantity";
}

export default function ProductDetailPage() {
  const params = useParams();
  const router = useRouter();
  const searchParams = useSearchParams();
  const id = params.id as string;
  const returnTo = searchParams.get("returnTo");
  const backHref = returnTo && returnTo.startsWith("/") ? returnTo : "/inventory/products";
  const backLabel = returnTo?.includes("/projects/") && returnTo.includes("tab=bom")
    ? "Back to BOM"
    : returnTo?.includes("/projects/")
      ? "Back to Project"
      : "Back to list";
  const queryClient = useQueryClient();
  const [editOpen, setEditOpen] = useState(false);
  const [deleteConfirmOpen, setDeleteConfirmOpen] = useState(false);
  const canManageProducts = useCanManageProducts();
  const canViewCost = useCanViewProductCost();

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
      const category = categories?.find(
        (item) => String(item.id) === String(values.category_id ?? product?.category_id)
      );
      const payload = isCableCategory(category ?? product?.category)
        ? cableFormValuesToProductPayload(values)
        : isBatteryCategory(category ?? product?.category)
          ? batteryFormValuesToProductPayload(values)
          : isInverterCategory(category ?? product?.category)
            ? inverterFormValuesToProductPayload(values)
            : isPanelCategory(category ?? product?.category)
              ? panelFormValuesToProductPayload(values)
              : formValuesToProductPayload(values);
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

  const deleteMutation = useMutation({
    mutationFn: async () => {
      const { data: res } = await api.delete(`/inventory/products/${id}`);
      return res.data as { archived?: boolean; referenced?: boolean } | null;
    },
    onSuccess: (result) => {
      queryClient.invalidateQueries({ queryKey: ["products"] });
      toast.success(
        result?.archived
          ? "Product archived because it is referenced in documents."
          : "Product deleted successfully."
      );
      setDeleteConfirmOpen(false);
      router.push("/inventory/products");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to delete product")),
  });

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
        <Link href={backHref} className="text-emerald-600 hover:underline">
          {backLabel}
        </Link>
      </div>
    );
  }

  const specs = mergeLegacyPanelSpecs(mergeLegacyInverterSpecs(product.specifications ?? {}));
  const cableProduct = isCableCategory(product.category) || product.pricing_method === "per_meter";
  const batteryProduct = isBatteryCategory(product.category);
  const inverterProduct = isInverterCategory(product.category);
  const panelProduct = isPanelCategory(product.category);
  const cableSpecEntries = Object.keys(CABLE_SPEC_LABELS)
    .filter((key) => specs[key] != null && specs[key] !== "")
    .map((key) => [key, specs[key]] as const);
  const batterySpecEntries = BATTERY_SPEC_KEYS.filter(
    (key) => specs[key] != null && specs[key] !== ""
  ).map((key) => [key, specs[key]] as const);
  const inverterSummaryEntries = INVERTER_SUMMARY_KEYS.filter(
    (key) => specs[key] != null && specs[key] !== ""
  ).map((key) => [key, specs[key]] as const);
  const inverterSpecEntries = INVERTER_SPEC_KEYS.filter(
    (key) => specs[key] != null && specs[key] !== ""
  ).map((key) => [key, specs[key]] as const);
  const panelSpecEntries = PANEL_SPEC_KEYS.filter(
    (key) => specs[key] != null && specs[key] !== ""
  ).map((key) => [key, specs[key]] as const);
  const hiddenSpecKeys = new Set([
    ...Object.keys(CABLE_SPEC_LABELS),
    ...BATTERY_SPEC_KEYS,
    ...INVERTER_SPEC_KEYS,
    ...PANEL_SPEC_KEYS,
    "pricing_method",
    "_solar_category",
    "mppt_trackers",
    "max_dc_input",
    "battery_compatible",
  ]);
  const otherSpecs = Object.entries(specs).filter(([key]) => !hiddenSpecKeys.has(key));
  const priceSuffix =
    product.pricing_method === "per_watt" ? "/Wp" : product.pricing_method === "per_meter" ? "/m" : "";

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex flex-wrap items-start gap-3">
        <Button variant="ghost" size={returnTo ? "sm" : "icon"} asChild>
          <Link href={backHref}>
            <ArrowLeft className="h-4 w-4" />
            {returnTo ? backLabel : null}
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
          <div className="flex shrink-0 gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setEditOpen(true)}
            >
              <Pencil className="mr-2 h-4 w-4" />
              Edit product
            </Button>
            <Button
              variant="outline"
              size="sm"
              className="text-destructive hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950/30"
              disabled={deleteMutation.isPending}
              onClick={() => setDeleteConfirmOpen(true)}
            >
              <Trash2 className="mr-2 h-4 w-4" />
              Delete
            </Button>
          </div>
        )}
      </div>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Pricing</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Pricing method: {pricingMethodLabel(product.pricing_method)}</p>
            {canViewCost && (
              <p>
                Standard cost: {formatBdt(product.standard_cost ?? 0)}
                {batteryProduct ? "/Pcs" : priceSuffix}
              </p>
            )}
            <p>
              Selling price: {formatBdt(product.selling_price)}
              {batteryProduct ? "/Pcs" : priceSuffix}
            </p>
            {canViewCost && product.selling_price > 0 && (
              <p>
                Margin:{" "}
                {(
                  (((product.selling_price - (product.standard_cost ?? 0)) / product.selling_price) *
                    100)
                ).toFixed(1)}
                %
              </p>
            )}
            <p>VAT rate: {product.vat_rate}%</p>
            <p>Unit: {batteryProduct ? BATTERY_QUOTATION_UNIT : product.unit ?? "pcs"}</p>
          </CardContent>
        </Card>

        {cableProduct && (
          <Card className="md:col-span-2">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Cable specifications
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-1 text-sm">
              {cableSpecEntries.length === 0 ? (
                <p className="text-muted-foreground">No cable specifications recorded.</p>
              ) : (
                cableSpecEntries.map(([key, value]) => (
                  <p key={key}>
                    {CABLE_SPEC_LABELS[key]}: {formatCableSpecValue(key, value)}
                  </p>
                ))
              )}
            </CardContent>
          </Card>
        )}

        {batteryProduct && !cableProduct && !inverterProduct && !panelProduct && (
          <Card className="md:col-span-2 lg:col-span-2">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Battery specifications
              </CardTitle>
            </CardHeader>
            <CardContent className="grid gap-1 text-sm sm:grid-cols-2">
              {batterySpecEntries.length === 0 ? (
                <p className="text-muted-foreground sm:col-span-2">
                  No battery specifications recorded.
                </p>
              ) : (
                batterySpecEntries.map(([key, value]) => (
                  <p key={key}>
                    {BATTERY_SPEC_LABELS[key]}: {formatBatterySpecValue(key, value)}
                  </p>
                ))
              )}
            </CardContent>
          </Card>
        )}

        {inverterProduct && !cableProduct && (
          <>
            <Card className="md:col-span-2">
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Inverter summary
                </CardTitle>
              </CardHeader>
              <CardContent className="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {inverterSummaryEntries.length === 0 ? (
                  <p className="text-muted-foreground sm:col-span-2 lg:col-span-3">
                    No inverter summary recorded.
                  </p>
                ) : (
                  inverterSummaryEntries.map(([key, value]) => (
                    <p key={key}>
                      {INVERTER_SPEC_LABELS[key]}: {formatInverterSpecValue(key, value)}
                    </p>
                  ))
                )}
              </CardContent>
            </Card>

            <Card className="md:col-span-2 lg:col-span-3">
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Inverter specifications
                </CardTitle>
              </CardHeader>
              <CardContent className="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {inverterSpecEntries.length === 0 ? (
                  <p className="text-muted-foreground sm:col-span-2 lg:col-span-3">
                    No inverter specifications recorded.
                  </p>
                ) : (
                  inverterSpecEntries.map(([key, value]) => (
                    <p key={key}>
                      {INVERTER_SPEC_LABELS[key]}: {formatInverterSpecValue(key, value)}
                    </p>
                  ))
                )}
              </CardContent>
            </Card>
          </>
        )}

        {panelProduct && !cableProduct && (
          <>
            <Card className="md:col-span-2">
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Panel summary
                </CardTitle>
              </CardHeader>
              <CardContent className="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <p>Brand: {formatPanelSpecValue("brand", specs.brand ?? product.brand)}</p>
                <p>Model: {formatPanelSpecValue("model", specs.model ?? product.model)}</p>
                <p>Wattage: {formatPanelWattage(product)}</p>
                {(["voc_v", "isc_a", "efficiency_percent"] as const).map((key) =>
                  specs[key] != null && specs[key] !== "" ? (
                    <p key={key}>
                      {PANEL_SPEC_LABELS[key]}: {formatPanelSpecValue(key, specs[key])}
                    </p>
                  ) : null
                )}
              </CardContent>
            </Card>

            <Card className="md:col-span-2 lg:col-span-3">
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  Panel specifications
                </CardTitle>
              </CardHeader>
              <CardContent className="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {panelSpecEntries.length === 0 ? (
                  <p className="text-muted-foreground sm:col-span-2 lg:col-span-3">
                    No panel specifications recorded.
                  </p>
                ) : (
                  panelSpecEntries.map(([key, value]) => (
                    <p key={key}>
                      {PANEL_SPEC_LABELS[key]}: {formatPanelSpecValue(key, value)}
                    </p>
                  ))
                )}
              </CardContent>
            </Card>
          </>
        )}

        {!cableProduct && !batteryProduct && !inverterProduct && !panelProduct && (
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
        )}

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

        {!cableProduct && !batteryProduct && !inverterProduct && !panelProduct && (
          <>
            <Card>
              <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">Identity</CardTitle>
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
                <CardTitle className="text-sm font-medium text-muted-foreground">Links</CardTitle>
              </CardHeader>
              <CardContent className="space-y-1 text-sm">
                <p>Default supplier: {product.default_supplier?.name ?? "—"}</p>
                <p>Inventory account ID: {product.inventory_account_id ?? "—"}</p>
              </CardContent>
            </Card>
          </>
        )}

        {product.description && (
          <Card className="md:col-span-2">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">Description</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">{product.description}</CardContent>
          </Card>
        )}

        {otherSpecs.length > 0 && (
          <Card className="md:col-span-2 lg:col-span-3">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Extended specifications
              </CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {otherSpecs.map(([key, value]) => (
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
        <ConfirmDialog
          open={deleteConfirmOpen}
          onOpenChange={setDeleteConfirmOpen}
          title="Delete this product?"
          description={
            <>
              You are about to remove{" "}
              <span className="font-medium text-foreground">{product.name}</span>
              {product.sku ? (
                <>
                  {" "}
                  (<span className="font-mono text-xs">{product.sku}</span>)
                </>
              ) : null}
              . If this product appears in quotations, purchase orders, GRNs, invoices, or stock
              movements, it will be archived instead of permanently removed.
            </>
          }
          confirmLabel="Delete product"
          cancelLabel="Keep product"
          isConfirming={deleteMutation.isPending}
          icon={Trash2}
          onConfirm={() => deleteMutation.mutate()}
        />
      )}

      {canManageProducts && (
        <ProductFormDialog
          open={editOpen}
          onOpenChange={setEditOpen}
          title="Edit product"
          categories={categories ?? []}
          initialProduct={product}
          onSubmit={updateMutation.mutate}
          isSubmitting={updateMutation.isPending}
          submitLabel="Save changes"
          full
          lookups={{
            suppliers: suppliers ?? [],
            inventoryAccounts: inventoryAccounts ?? [],
          }}
        />
      )}
    </div>
  );
}
