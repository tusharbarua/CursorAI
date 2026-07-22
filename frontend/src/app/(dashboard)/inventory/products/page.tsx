"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { toast } from "sonner";
import { ProductFormDialog } from "@/components/inventory/product-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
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
import api from "@/lib/api";
import {
  getApiErrorMessage,
  getApiFieldErrors,
  getDeletedProductSkuConflict,
  type ProductSkuConflictError,
} from "@/lib/api-error";
import { useCanManageProducts, useCanViewProductCost } from "@/hooks/use-can-action";
import {
  BATTERY_TYPES,
  isBatteryCategory,
} from "@/lib/battery-product-form";
import {
  CABLE_CROSS_SECTIONS,
  CABLE_TYPES,
  findCableCategory,
  isCableCategory,
} from "@/lib/cable-product-form";
import {
  INVERTER_TYPES,
  isInverterCategory,
} from "@/lib/inverter-product-form";
import {
  isPanelCategory,
} from "@/lib/solar-panel-product-form";
import { formatBdt } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { Product, ProductCategory } from "@/types/inventory";

export default function ProductsPage() {
  const queryClient = useQueryClient();
  const canManageProducts = useCanManageProducts();
  const canViewCost = useCanViewProductCost();
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState("all");
  const [listMode, setListMode] = useState<"active" | "archived">("active");
  const [cableCategory, setCableCategory] = useState("all");
  const [voltageV, setVoltageV] = useState("");
  const [crossSection, setCrossSection] = useState("all");
  const [manufacturer, setManufacturer] = useState("");
  const [cableType, setCableType] = useState("all");
  const [batteryType, setBatteryType] = useState("all");
  const [voltageLevelType, setVoltageLevelType] = useState("all");
  const [storedEnergyKwh, setStoredEnergyKwh] = useState("");
  const [origin, setOrigin] = useState("");
  const [modelNumber, setModelNumber] = useState("");
  const [inverterType, setInverterType] = useState("all");
  const [brand, setBrand] = useState("");
  const [model, setModel] = useState("");
  const [capacityKw, setCapacityKw] = useState("");
  const [wattage, setWattage] = useState("");
  const [efficiencyPercent, setEfficiencyPercent] = useState("");
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [deletedConflict, setDeletedConflict] = useState<ProductSkuConflictError | null>(null);

  const { data: categories } = useQuery({
    queryKey: ["product-categories"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<ProductCategory>>(
        "/inventory/product-categories",
        { params: { per_page: 100 } }
      );
      return res.data;
    },
  });

  const cableCategoryRecord = categories?.find((cat) => isCableCategory(cat));
  const batteryCategoryRecord = categories?.find((cat) => isBatteryCategory(cat));
  const inverterCategoryRecord = categories?.find((cat) => isInverterCategory(cat));
  const panelCategoryRecord = categories?.find((cat) => isPanelCategory(cat));
  const showCableFilters =
    categoryId !== "all" && cableCategoryRecord && String(cableCategoryRecord.id) === categoryId;
  const showBatteryFilters =
    categoryId !== "all" && batteryCategoryRecord && String(batteryCategoryRecord.id) === categoryId;
  const showInverterFilters =
    categoryId !== "all" && inverterCategoryRecord && String(inverterCategoryRecord.id) === categoryId;
  const showPanelFilters =
    categoryId !== "all" && panelCategoryRecord && String(panelCategoryRecord.id) === categoryId;

  const { data, isLoading } = useQuery({
    queryKey: ["products", search, categoryId, listMode, cableCategory, voltageV, crossSection, manufacturer, cableType, batteryType, voltageLevelType, storedEnergyKwh, origin, modelNumber, inverterType, brand, model, capacityKw, wattage, efficiencyPercent, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Product>>(
        "/inventory/products",
        {
          params: {
            search: search || undefined,
            category_id: categoryId === "all" ? undefined : categoryId,
            trashed: listMode === "archived" ? "only" : undefined,
            cable_category: showCableFilters && cableCategory !== "all" ? cableCategory : undefined,
            voltage_v: (showCableFilters || showBatteryFilters) && voltageV ? voltageV : undefined,
            cross_section_mm2: showCableFilters && crossSection !== "all" ? crossSection : undefined,
            manufacturer: (showCableFilters || showBatteryFilters) && manufacturer ? manufacturer : undefined,
            cable_type: showCableFilters && cableType !== "all" ? cableType : undefined,
            battery_type: showBatteryFilters && batteryType !== "all" ? batteryType : undefined,
            voltage_level_type: showBatteryFilters && voltageLevelType !== "all" ? voltageLevelType : undefined,
            stored_energy_kwh: showBatteryFilters && storedEnergyKwh ? storedEnergyKwh : undefined,
            model_number: showBatteryFilters && modelNumber ? modelNumber : undefined,
            inverter_type: showInverterFilters && inverterType !== "all" ? inverterType : undefined,
            brand: (showInverterFilters || showPanelFilters) && brand ? brand : undefined,
            model: (showInverterFilters || showPanelFilters) && model ? model : undefined,
            capacity_kw: showInverterFilters && capacityKw ? capacityKw : undefined,
            wattage: showPanelFilters && wattage ? wattage : undefined,
            efficiency_percent: showPanelFilters && efficiencyPercent ? efficiencyPercent : undefined,
            origin:
              (showBatteryFilters && origin) || (showInverterFilters && origin) || (showPanelFilters && origin)
                ? origin
                : undefined,
            page,
            per_page: 25,
          },
        }
      );
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: Record<string, unknown>) => {
      await api.post("/inventory/products", payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["products"] });
      toast.success("Product created");
      setFieldErrors({});
      setDeletedConflict(null);
      setDialogOpen(false);
    },
    onError: (error) => {
      const conflict = getDeletedProductSkuConflict(error);
      setDeletedConflict(conflict);
      setFieldErrors(conflict?.fieldErrors ?? getApiFieldErrors(error));
      toast.error(getApiErrorMessage(error, "Failed to create product"));
    },
  });

  const restoreMutation = useMutation({
    mutationFn: async (productId: number) => {
      await api.post(`/inventory/products/${productId}/restore`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["products"] });
      toast.success("Product restored");
      setDeletedConflict(null);
      setFieldErrors({});
      setDialogOpen(false);
      setListMode("active");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to restore product")),
  });

  const restoreFromListMutation = useMutation({
    mutationFn: async (productId: number) => {
      await api.post(`/inventory/products/${productId}/restore`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["products"] });
      toast.success("Product restored");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to restore product")),
  });

  const openCreateDialog = () => {
    setFieldErrors({});
    setDeletedConflict(null);
    setDialogOpen(true);
  };

  const defaultCableCategoryId = findCableCategory(categories ?? [])?.id;
  const createInitialValues = useMemo(
    () =>
      defaultCableCategoryId
        ? { category_id: String(defaultCableCategoryId), cable_category: "DC" }
        : undefined,
    [defaultCableCategoryId]
  );

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Products"
        description="Solar panels, inverters, batteries, and EPC materials"
      >
        {canManageProducts && (
          <Button
            onClick={openCreateDialog}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            New product
          </Button>
        )}
      </PageHeader>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search SKU, name, brand…"
        />
        <Select
          value={listMode}
          onValueChange={(v) => {
            setListMode(v as "active" | "archived");
            setPage(1);
          }}
        >
          <SelectTrigger className="w-[160px]">
            <SelectValue placeholder="List" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="active">Active products</SelectItem>
            <SelectItem value="archived">Archived products</SelectItem>
          </SelectContent>
        </Select>
        <Select
          value={categoryId}
          onValueChange={(v) => {
            setCategoryId(v);
            setPage(1);
          }}
        >
          <SelectTrigger className="w-[200px]">
            <SelectValue placeholder="Category" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All categories</SelectItem>
            {categories?.map((cat) => (
              <SelectItem key={cat.id} value={String(cat.id)}>
                {cat.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {showCableFilters && (
          <>
            <Select
              value={cableCategory}
              onValueChange={(v) => {
                setCableCategory(v);
                setPage(1);
              }}
            >
              <SelectTrigger className="w-[140px]">
                <SelectValue placeholder="DC/AC" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">All DC/AC</SelectItem>
                <SelectItem value="DC">DC</SelectItem>
                <SelectItem value="AC">AC</SelectItem>
              </SelectContent>
            </Select>
            <Input
              className="w-[120px]"
              placeholder="Voltage (V)"
              value={voltageV}
              onChange={(e) => {
                setVoltageV(e.target.value);
                setPage(1);
              }}
            />
            <Select
              value={crossSection}
              onValueChange={(v) => {
                setCrossSection(v);
                setPage(1);
              }}
            >
              <SelectTrigger className="w-[150px]">
                <SelectValue placeholder="Cross section" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">All sections</SelectItem>
                {CABLE_CROSS_SECTIONS.map((section) => (
                  <SelectItem key={section} value={section}>
                    {section} mm²
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Input
              className="w-[160px]"
              placeholder="Manufacturer"
              value={manufacturer}
              onChange={(e) => {
                setManufacturer(e.target.value);
                setPage(1);
              }}
            />
            <Select
              value={cableType}
              onValueChange={(v) => {
                setCableType(v);
                setPage(1);
              }}
            >
              <SelectTrigger className="w-[160px]">
                <SelectValue placeholder="Cable type" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">All types</SelectItem>
                {CABLE_TYPES.map((type) => (
                  <SelectItem key={type} value={type}>
                    {type}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </>
        )}
        {showBatteryFilters && (
          <>
            <Select
              value={batteryType}
              onValueChange={(v) => {
                setBatteryType(v);
                setPage(1);
              }}
            >
              <SelectTrigger className="w-[150px]">
                <SelectValue placeholder="Battery type" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">All types</SelectItem>
                {BATTERY_TYPES.map((type) => (
                  <SelectItem key={type} value={type}>
                    {type}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Select
              value={voltageLevelType}
              onValueChange={(v) => {
                setVoltageLevelType(v);
                setPage(1);
              }}
            >
              <SelectTrigger className="w-[160px]">
                <SelectValue placeholder="Voltage level" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">All levels</SelectItem>
                <SelectItem value="High Voltage">High Voltage</SelectItem>
                <SelectItem value="Low Voltage">Low Voltage</SelectItem>
              </SelectContent>
            </Select>
            <Input
              className="w-[120px]"
              placeholder="Voltage (V)"
              value={voltageV}
              onChange={(e) => {
                setVoltageV(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[130px]"
              placeholder="Energy (kWh)"
              value={storedEnergyKwh}
              onChange={(e) => {
                setStoredEnergyKwh(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[160px]"
              placeholder="Manufacturer"
              value={manufacturer}
              onChange={(e) => {
                setManufacturer(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[140px]"
              placeholder="Origin"
              value={origin}
              onChange={(e) => {
                setOrigin(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[160px]"
              placeholder="Model number"
              value={modelNumber}
              onChange={(e) => {
                setModelNumber(e.target.value);
                setPage(1);
              }}
            />
          </>
        )}
        {showInverterFilters && (
          <>
            <Select
              value={inverterType}
              onValueChange={(v) => {
                setInverterType(v);
                setPage(1);
              }}
            >
              <SelectTrigger className="w-[140px]">
                <SelectValue placeholder="Type" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">All types</SelectItem>
                {INVERTER_TYPES.map((type) => (
                  <SelectItem key={type} value={type}>
                    {type}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Input
              className="w-[140px]"
              placeholder="Brand"
              value={brand}
              onChange={(e) => {
                setBrand(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[160px]"
              placeholder="Model"
              value={model}
              onChange={(e) => {
                setModel(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[120px]"
              placeholder="Capacity (kW)"
              value={capacityKw}
              onChange={(e) => {
                setCapacityKw(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[140px]"
              placeholder="Origin"
              value={origin}
              onChange={(e) => {
                setOrigin(e.target.value);
                setPage(1);
              }}
            />
          </>
        )}
        {showPanelFilters && (
          <>
            <Input
              className="w-[140px]"
              placeholder="Brand"
              value={brand}
              onChange={(e) => {
                setBrand(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[160px]"
              placeholder="Model"
              value={model}
              onChange={(e) => {
                setModel(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[120px]"
              placeholder="Wattage (W)"
              value={wattage}
              onChange={(e) => {
                setWattage(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[140px]"
              placeholder="Origin"
              value={origin}
              onChange={(e) => {
                setOrigin(e.target.value);
                setPage(1);
              }}
            />
            <Input
              className="w-[120px]"
              placeholder="Efficiency (%)"
              value={efficiencyPercent}
              onChange={(e) => {
                setEfficiencyPercent(e.target.value);
                setPage(1);
              }}
            />
          </>
        )}
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>SKU</TableHead>
              <TableHead>Name</TableHead>
              <TableHead>Category</TableHead>
              <TableHead>Brand / Model</TableHead>
              {canViewCost && <TableHead className="text-right">Cost</TableHead>}
              <TableHead className="text-right">Price</TableHead>
              <TableHead>Solar specs</TableHead>
              <TableHead>Status</TableHead>
              {listMode === "archived" && canManageProducts ? <TableHead>Actions</TableHead> : null}
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={canViewCost ? (listMode === "archived" ? 9 : 8) : (listMode === "archived" ? 8 : 7)} className="text-center text-muted-foreground">
                  Loading products…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={canViewCost ? (listMode === "archived" ? 9 : 8) : (listMode === "archived" ? 8 : 7)} className="text-center text-muted-foreground">
                  {listMode === "archived" ? "No archived products found" : "No products found"}
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((product) => (
              <TableRow key={product.id} className="hover:bg-muted/50">
                <TableCell className="font-mono text-sm">
                  {listMode === "archived" ? (
                    product.sku ?? "—"
                  ) : (
                    <Link
                      href={`/inventory/products/${product.id}`}
                      className="text-emerald-700 hover:underline dark:text-emerald-400"
                    >
                      {product.sku ?? "—"}
                    </Link>
                  )}
                </TableCell>
                <TableCell className="font-medium">
                  {listMode === "archived" ? (
                    product.name
                  ) : (
                    <Link href={`/inventory/products/${product.id}`}>{product.name}</Link>
                  )}
                </TableCell>
                <TableCell>{product.category?.name ?? "—"}</TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {[product.brand, product.model].filter(Boolean).join(" / ") || "—"}
                </TableCell>
                {canViewCost && (
                  <TableCell className="text-right tabular-nums">
                    {formatBdt(product.standard_cost ?? 0)}
                    {product.pricing_method === "per_watt"
                      ? "/Wp"
                      : product.pricing_method === "per_meter"
                        ? "/m"
                        : ""}
                  </TableCell>
                )}
                <TableCell className="text-right tabular-nums">
                  {formatBdt(product.selling_price)}
                  {product.pricing_method === "per_watt"
                    ? "/Wp"
                    : product.pricing_method === "per_meter"
                      ? "/m"
                      : ""}
                </TableCell>
                <TableCell className="text-xs text-muted-foreground">
                  {product.wattage ? `${product.wattage}W` : ""}
                  {product.capacity ? ` · ${product.capacity} cap` : ""}
                  {!product.wattage && !product.capacity && "—"}
                </TableCell>
                <TableCell>
                  <StatusBadge status={listMode === "archived" ? "archived" : product.is_active ? "active" : "inactive"} />
                </TableCell>
                {listMode === "archived" && canManageProducts ? (
                  <TableCell>
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={restoreFromListMutation.isPending}
                      onClick={() => restoreFromListMutation.mutate(product.id)}
                    >
                      Restore
                    </Button>
                  </TableCell>
                ) : null}
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>

      {canManageProducts && (
        <ProductFormDialog
          open={dialogOpen}
          onOpenChange={(open) => {
            setDialogOpen(open);
            if (!open) {
              setFieldErrors({});
              setDeletedConflict(null);
            }
          }}
          title="New product"
          categories={categories ?? []}
          initialValues={createInitialValues}
          onSubmit={createMutation.mutate}
          isSubmitting={createMutation.isPending}
          submitLabel="Create"
          fieldErrors={fieldErrors}
          deletedConflict={deletedConflict}
          onRestoreDeleted={
            deletedConflict
              ? () => restoreMutation.mutate(deletedConflict.deletedProduct.id)
              : undefined
          }
          isRestoring={restoreMutation.isPending}
        />
      )}
    </div>
  );
}
