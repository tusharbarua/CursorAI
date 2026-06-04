"use client";

import { useCallback, useRef, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { AlertCircle, ChevronDown, Package, Plus, Search, Trash2, ArrowDown, ArrowUp } from "lucide-react";
import { Button } from "@/components/ui/button";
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
import {
  fetchQuotationProductCategories,
  fetchQuotationProducts,
} from "@/lib/quotation-products-api";
import { formatBdt } from "@/lib/format";
import {
  applyInstallationPricingToLines,
  buildInstallationLineFromProduct,
  buildSimplePerWattLineFromProduct,
  coerceTiersInput,
  enrichPanelLineSpecs,
  formatTierRange,
  isPerWattTieredLine,
  isPerWattTieredProduct,
  isSimplePerWattLine,
  isSimplePerWattProduct,
  isPerWattProduct,
  tiersFromSpecifications,
  type WattPriceTier,
} from "@/lib/installation-pricing";
import {
  buildPerMeterLineFromProduct,
  isPerMeterLine,
  isPerMeterProduct,
} from "@/lib/per-meter-pricing";
import {
  buildBatteryLineFromProduct,
  isBatteryLine,
  isBatteryProduct,
} from "@/lib/battery-product-form";
import {
  buildInverterLineFromProduct,
  isInverterProduct,
} from "@/lib/inverter-product-form";
import {
  buildPanelLineFromProduct,
  isPanelProduct,
} from "@/lib/solar-panel-product-form";
import type { Product } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";

const SPEC_LABELS: Record<string, string> = {
  brand: "Brand",
  model: "Model",
  wattage: "Wattage",
  capacity: "Capacity",
  voltage: "Voltage",
  current_rating: "Current Rating",
  description: "Description",
  cell_type: "Cell Type",
  efficiency: "Efficiency",
  dimensions: "Dimensions",
  weight_kg: "Weight",
  warranty_months: "Warranty",
  sku: "SKU",
  notes: "Notes",
  cable_category: "Cable category",
  voltage_v: "Voltage",
  cross_section_mm2: "Cross section",
  ampere_rating_a: "Ampere rating (@30°C)",
  cable_type: "Cable type",
  manufacturer: "Manufacturer",
  battery_type: "Battery type",
  voltage_level_type: "Voltage level",
  stored_energy_kwh: "Energy",
  usable_energy_kwh: "Usable energy",
  max_charge_discharge_rate_c: "Max charge/discharge rate",
  recommended_charge_discharge_rate_c: "Recommended charge/discharge rate",
  max_charge_current_a: "Max charge current",
  max_discharge_current_a: "Max discharge current",
  dod_percent: "DoD",
  unit_pack_size_kwh: "Unit pack size",
  number_of_packs: "Number of packs",
  eol: "EoL",
  life_cycle_cycles: "Life cycle",
  warranty: "Warranty",
  model_number: "Model number",
  origin: "Origin",
};

const HIDDEN_SPEC_KEYS = new Set([
  "pricing_mode",
  "pricing_method",
  "watt_price_tiers",
  "system_watts",
  "rate_per_watt",
  "_panel_wattage",
  "_solar_category",
]);

const SPEC_ORDER = [
  "brand",
  "model",
  "wattage",
  "capacity",
  "voltage",
  "current_rating",
  "description",
];

function specLabel(key: string): string {
  const normalized = key.toLowerCase();
  return SPEC_LABELS[normalized] ?? normalized.replace(/_/g, " ").replace(/\b\w/g, (c) => c.toUpperCase());
}

function normalizeSpecValue(value: unknown): string | null {
  if (value === null || value === undefined || value === "") return null;
  if (typeof value === "boolean") return value ? "Yes" : null;
  const text = String(value).replace(/\s+/g, " ").trim();
  return text || null;
}

function orderedSpecEntries(specs?: Record<string, unknown>): Array<[string, string]> {
  if (!specs) return [];
  const entries: Array<[string, string]> = [];
  const used = new Set<string>();

  for (const key of SPEC_ORDER) {
    if (!(key in specs)) continue;
    if (HIDDEN_SPEC_KEYS.has(key)) continue;
    const value = normalizeSpecValue(specs[key]);
    if (!value) continue;
    entries.push([key, value]);
    used.add(key);
  }

  Object.keys(specs)
    .filter((key) => !used.has(key))
    .sort((a, b) => a.localeCompare(b))
    .forEach((key) => {
      if (HIDDEN_SPEC_KEYS.has(key)) return;
      const value = normalizeSpecValue(specs[key]);
      if (value) entries.push([key, value]);
    });

  return entries;
}

function productSpecs(product: Product): Record<string, string | number> {
  const specs: Record<string, string | number> = {};
  if (product.brand) specs.brand = product.brand;
  if (product.model) specs.model = product.model;
  if (product.wattage) specs.wattage = `${product.wattage}W`;
  if (product.capacity) specs.capacity = String(product.capacity);
  if (product.voltage) specs.voltage = String(product.voltage);
  if (product.description) specs.description = product.description;
  if (product.specifications && typeof product.specifications === "object") {
    Object.entries(product.specifications).forEach(([k, v]) => {
      if (v == null || HIDDEN_SPEC_KEYS.has(k)) return;
      if (typeof v === "object") return;
      specs[k] = String(v);
    });
  }
  return specs;
}

function specsToText(specs?: Record<string, unknown>): string {
  if (!specs) return "";
  return orderedSpecEntries(specs)
    .map(([key, value]) => `${specLabel(key)}: ${value}`)
    .join("\n");
}

function preservePricingSpecs(specs?: Record<string, unknown>): Record<string, unknown> {
  if (!specs) return {};

  const preserved: Record<string, unknown> = {};
  for (const key of HIDDEN_SPEC_KEYS) {
    const value = specs[key];
    if (value == null) continue;

    if (key === "watt_price_tiers") {
      const tiers = coerceTiersInput(value);
      if (tiers) preserved.watt_price_tiers = tiers;
      continue;
    }

    if (typeof value !== "object") {
      preserved[key] = value;
    }
  }

  return preserved;
}

function textToSpecs(text: string): Record<string, string> | undefined {
  const trimmed = text.trim();
  if (!trimmed) return undefined;
  const specs: Record<string, string> = {};
  trimmed.split("\n").forEach((line) => {
    const idx = line.indexOf(":");
    if (idx > 0) {
      const rawKey = line.slice(0, idx).trim().replace(/\s+/g, "_").toLowerCase();
      const normalizedKey = Object.keys(SPEC_LABELS).find(
        (key) => specLabel(key).toLowerCase() === rawKey.replace(/_/g, " ")
      ) ?? rawKey;
      specs[normalizedKey] = line.slice(idx + 1).trim();
    }
  });
  return Object.keys(specs).length ? specs : { notes: trimmed };
}

function calcLineTotal(
  line: QuotationLine,
  vatEnabled: boolean,
  vatInclusive: boolean
): number {
  const qty = line.quantity || 0;
  const price = line.unit_price || 0;
  const discount = line.discount_amount ?? 0;
  const vatRate = vatEnabled ? (line.vat_rate ?? 15) / 100 : 0;
  const gross = Math.max(0, qty * price - discount);

  if (!vatEnabled) return gross;
  if (vatInclusive) return gross;
  return gross + gross * vatRate;
}

function lineFromProduct(
  product: Product,
  defaultVatRate: number,
  vatEnabled: boolean,
  existingLines: QuotationLine[] = [],
  capacityKw?: number | null
): QuotationLine {
  if (isPerWattTieredProduct(product)) {
    return buildInstallationLineFromProduct(product, existingLines, defaultVatRate, vatEnabled, capacityKw);
  }

  if (isSimplePerWattProduct(product)) {
    return buildSimplePerWattLineFromProduct(product, existingLines, defaultVatRate, vatEnabled, capacityKw);
  }

  if (isPerMeterProduct(product)) {
    return buildPerMeterLineFromProduct(product, defaultVatRate, vatEnabled);
  }

  if (isBatteryProduct(product)) {
    return buildBatteryLineFromProduct(product, defaultVatRate, vatEnabled);
  }

  if (isInverterProduct(product)) {
    return buildInverterLineFromProduct(product, defaultVatRate, vatEnabled);
  }

  if (isPanelProduct(product) && !isPerWattProduct(product)) {
    return buildPanelLineFromProduct(product, defaultVatRate, vatEnabled);
  }

  const specs = enrichPanelLineSpecs(product, productSpecs(product));

  return {
    product_id: product.id,
    description: product.name,
    specifications: specs,
    quantity: 1,
    unit: product.unit ?? "pcs",
    unit_price: product.selling_price,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}

function mergeOrAddProductLine(
  lines: QuotationLine[],
  product: Product,
  defaultVatRate: number,
  vatEnabled: boolean,
  capacityKw?: number | null
): QuotationLine[] {
  if (isPerWattProduct(product)) {
    const existingIndex = lines.findIndex((line) => line.product_id === product.id);
    if (existingIndex >= 0) {
      const next = [...lines];
      next[existingIndex] = lineFromProduct(
        product,
        defaultVatRate,
        vatEnabled,
        lines.filter((_, index) => index !== existingIndex),
        capacityKw
      );
      return next;
    }

    return [...lines, lineFromProduct(product, defaultVatRate, vatEnabled, lines, capacityKw)];
  }

  const existingIndex = lines.findIndex((line) => line.product_id === product.id);
  if (existingIndex >= 0) {
    const next = [...lines];
    const existing = next[existingIndex];
    next[existingIndex] = {
      ...existing,
      quantity: (existing.quantity || 0) + 1,
    };
    return next;
  }

  return [...lines, lineFromProduct(product, defaultVatRate, vatEnabled, lines, capacityKw)];
}

interface ProductPickerDropdownProps {
  products: Product[];
  isLoading: boolean;
  isError: boolean;
  onSelect: (product: Product) => void;
}

function ProductPickerDropdown({ products, isLoading, isError, onSelect }: ProductPickerDropdownProps) {
  if (isError) {
    return (
      <div className="flex items-center gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
        <AlertCircle className="h-4 w-4 shrink-0" />
        Could not load products. Check your connection and try again.
      </div>
    );
  }
  if (isLoading) {
    return <div className="rounded-md border px-3 py-2 text-sm text-muted-foreground">Loading products…</div>;
  }
  if (products.length === 0) {
    return (
      <div className="rounded-md border px-3 py-2 text-sm text-muted-foreground">
        No products found. Add products in Inventory or try a different search.
      </div>
    );
  }
  return (
    <div className="max-h-56 overflow-y-auto rounded-md border bg-background shadow-md">
      {products.map((p) => (
        <button
          key={p.id}
          type="button"
          className="flex w-full items-start gap-3 border-b px-3 py-2.5 text-left text-sm hover:bg-emerald-50 last:border-0"
          onMouseDown={(e) => e.preventDefault()}
          onClick={() => onSelect(p)}
        >
          <Package className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
          <span className="min-w-0 flex-1">
            <span className="block font-medium">{p.name}</span>
            <span className="mt-0.5 block text-xs text-muted-foreground">
              {p.sku && <>SKU: {p.sku} · </>}
              {p.category?.name ?? "Uncategorized"} · {p.unit ?? "pcs"}
            </span>
          </span>
          <span className="shrink-0 text-right text-xs font-medium text-emerald-700">
            {isPerWattTieredProduct(p) ? (
              <>Per-watt tiers</>
            ) : isSimplePerWattProduct(p) ? (
              <>{formatBdt(p.selling_price)}/Wp</>
            ) : isPerMeterProduct(p) ? (
              <>{formatBdt(p.selling_price)}/m</>
            ) : (
              formatBdt(p.selling_price)
            )}
            {p.vat_rate != null && <span className="block font-normal text-muted-foreground">VAT {p.vat_rate}%</span>}
          </span>
        </button>
      ))}
    </div>
  );
}

interface QuotationLineBuilderProps {
  lines: QuotationLine[];
  onChange: (lines: QuotationLine[]) => void;
  editable: boolean;
  defaultVatRate?: number;
  vatEnabled?: boolean;
  vatInclusive?: boolean;
  capacityKw?: number | null;
}

export function QuotationLineBuilder({
  lines,
  onChange,
  editable,
  defaultVatRate = 15,
  vatEnabled = true,
  vatInclusive = false,
  capacityKw = null,
}: QuotationLineBuilderProps) {
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState<string>("all");
  const [pickerOpen, setPickerOpen] = useState(false);
  const [linePickerIndex, setLinePickerIndex] = useState<number | null>(null);
  const [lineSearch, setLineSearch] = useState("");
  const searchRef = useRef<HTMLInputElement>(null);

  const setLinesWithPricing = useCallback(
    (next: QuotationLine[]) => {
      onChange(applyInstallationPricingToLines(next, capacityKw));
    },
    [onChange, capacityKw]
  );

  const updateInstallationTier = (
    lineIndex: number,
    tierIndex: number,
    field: keyof WattPriceTier,
    value: string
  ) => {
    const tiers = tiersFromSpecifications(lines[lineIndex].specifications);
    const updated = [...tiers];
    if (field === "max_watts") {
      updated[tierIndex] = {
        ...updated[tierIndex],
        max_watts: value.trim() === "" ? null : Number(value) || 0,
      };
    } else {
      updated[tierIndex] = {
        ...updated[tierIndex],
        [field]: Number(value) || 0,
      };
    }

    const next = [...lines];
    next[lineIndex] = {
      ...next[lineIndex],
      specifications: {
        ...next[lineIndex].specifications,
        watt_price_tiers: updated,
      },
    };
    setLinesWithPricing(next);
  };

  const { data: categories } = useQuery({
    queryKey: ["quotation-product-categories"],
    queryFn: fetchQuotationProductCategories,
    staleTime: 60_000,
  });

  const {
    data: products = [],
    isLoading,
    isError,
    refetch,
  } = useQuery({
    queryKey: ["quotation-products", search, categoryId],
    queryFn: () =>
      fetchQuotationProducts({
        search: search || undefined,
        category_id: categoryId !== "all" ? categoryId : undefined,
        per_page: 100,
      }),
    enabled: editable,
    staleTime: 30_000,
    refetchOnMount: "always",
  });

  const {
    data: lineProducts = [],
    isLoading: lineProductsLoading,
    isError: lineProductsError,
  } = useQuery({
    queryKey: ["quotation-products-line", lineSearch, categoryId, linePickerIndex],
    queryFn: () =>
      fetchQuotationProducts({
        search: lineSearch || undefined,
        category_id: categoryId !== "all" ? categoryId : undefined,
        per_page: 50,
      }),
    enabled: editable && linePickerIndex !== null,
    staleTime: 15_000,
  });

  const filteredProducts = products;

  const addCustomLine = () => {
    setLinesWithPricing([
      ...lines,
      {
        description: "",
        quantity: 1,
        unit: "pcs",
        unit_price: 0,
        discount_amount: 0,
        vat_rate: vatEnabled ? defaultVatRate : 0,
        item_type: "custom",
      },
    ]);
  };

  const addFromProduct = (product: Product) => {
    setLinesWithPricing(mergeOrAddProductLine(lines, product, defaultVatRate, vatEnabled, capacityKw));
    setSearch("");
    setPickerOpen(false);
    setLinePickerIndex(null);
    setLineSearch("");
  };

  const applyProductToLine = (index: number, product: Product) => {
    const withoutCurrent = lines.filter((_, i) => i !== index);
    const existingIndex = withoutCurrent.findIndex((line) => line.product_id === product.id);

    if (existingIndex >= 0 && !isPerWattProduct(product)) {
      const next = [...withoutCurrent];
      const existing = next[existingIndex];
      next[existingIndex] = {
        ...existing,
        quantity: (existing.quantity || 0) + (lines[index].quantity || 1),
      };
      setLinesWithPricing(next);
    } else if (existingIndex >= 0 && isPerWattProduct(product)) {
      const next = [...withoutCurrent];
      next[existingIndex] = lineFromProduct(
        product,
        defaultVatRate,
        vatEnabled,
        withoutCurrent.filter((_, i) => i !== existingIndex),
        capacityKw
      );
      setLinesWithPricing(next);
    } else {
      const next = [...lines];
      next[index] = lineFromProduct(product, defaultVatRate, vatEnabled, withoutCurrent, capacityKw);
      setLinesWithPricing(next);
    }

    setLinePickerIndex(null);
    setLineSearch("");
  };

  const updateLine = (index: number, patch: Partial<QuotationLine>) => {
    const next = [...lines];
    const merged = { ...next[index], ...patch };
    if (isBatteryLine(merged.specifications)) {
      merged.unit = "Pcs";
    }
    next[index] = merged;
    setLinesWithPricing(next);
  };

  const moveLine = (index: number, dir: -1 | 1) => {
    const next = [...lines];
    const target = index + dir;
    if (target < 0 || target >= next.length) return;
    [next[index], next[target]] = [next[target], next[index]];
    setLinesWithPricing(next);
  };

  const removeLine = (index: number) => setLinesWithPricing(lines.filter((_, i) => i !== index));

  const estimatedTotal = lines.reduce(
    (sum, line) => sum + calcLineTotal(line, vatEnabled, vatInclusive),
    0
  );

  return (
    <div className="space-y-4">
      {editable && (
        <div className="rounded-lg border bg-muted/30 p-4 space-y-3">
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex-1 min-w-[220px] space-y-1">
              <Label className="text-xs">Add from inventory</Label>
              <div className="relative">
                <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                <Input
                  ref={searchRef}
                  className="pl-8 pr-8"
                  placeholder="Search product name, SKU, brand…"
                  value={search}
                  onChange={(e) => {
                    setSearch(e.target.value);
                    setPickerOpen(true);
                  }}
                  onFocus={() => setPickerOpen(true)}
                  onBlur={() => setTimeout(() => setPickerOpen(false), 180)}
                />
                <ChevronDown className="absolute right-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
              </div>
            </div>
            <div className="w-44 space-y-1">
              <Label className="text-xs">Category</Label>
              <Select
                value={categoryId}
                onValueChange={(v) => {
                  setCategoryId(v);
                  setPickerOpen(true);
                  void refetch();
                }}
              >
                <SelectTrigger>
                  <SelectValue placeholder="All categories" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All categories</SelectItem>
                  {categories?.map((c) => (
                    <SelectItem key={c.id} value={String(c.id)}>
                      {c.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <Button type="button" variant="outline" onClick={addCustomLine}>
              <Plus className="mr-1 h-4 w-4" /> Custom item
            </Button>
          </div>

          {pickerOpen && (
            <ProductPickerDropdown
              products={filteredProducts}
              isLoading={isLoading}
              isError={isError}
              onSelect={addFromProduct}
            />
          )}

          <p className="text-xs text-muted-foreground">
            Prices are fetched live from inventory. {products.length} product{products.length !== 1 ? "s" : ""} available
            {categoryId !== "all" ? " in selected category" : ""}.
          </p>
        </div>
      )}

      <div className="space-y-3">
        {lines.map((line, index) => (
          <div key={index} className="rounded-lg border p-4 space-y-3">
            {editable && (
              <div className="relative space-y-1">
                <Label className="text-xs">Replace with inventory product</Label>
                <Input
                  placeholder="Search to link product…"
                  value={linePickerIndex === index ? lineSearch : line.description}
                  onChange={(e) => {
                    setLinePickerIndex(index);
                    setLineSearch(e.target.value);
                  }}
                  onFocus={() => {
                    setLinePickerIndex(index);
                    setLineSearch(line.description);
                  }}
                  onBlur={() => setTimeout(() => setLinePickerIndex(null), 180)}
                />
                {linePickerIndex === index && (
                  <div className="absolute z-20 mt-1 w-full">
                    <ProductPickerDropdown
                      products={lineProducts}
                      isLoading={lineProductsLoading}
                      isError={lineProductsError}
                      onSelect={(p) => applyProductToLine(index, p)}
                    />
                  </div>
                )}
              </div>
            )}

            <div className="grid gap-3 lg:grid-cols-12">
              <div className="lg:col-span-5 space-y-1">
                <Label className="text-xs">Description</Label>
                <Input
                  placeholder="Product / service name"
                  value={line.description}
                  disabled={!editable}
                  onChange={(e) => updateLine(index, { description: e.target.value })}
                />
              </div>
              <div className="lg:col-span-2 space-y-1">
                <Label className="text-xs">
                  {isPerMeterLine(line) ? "Required length (m)" : "Qty"}
                </Label>
                <Input
                  type="number"
                  min={0}
                  step="any"
                  value={line.quantity}
                  disabled={!editable}
                  onChange={(e) =>
                    updateLine(index, { quantity: parseFloat(e.target.value) || 0 })
                  }
                />
              </div>
              <div className="lg:col-span-1 space-y-1">
                <Label className="text-xs">Unit</Label>
                <Input
                  value={line.unit}
                  disabled={!editable || isBatteryLine(line.specifications)}
                  onChange={(e) => updateLine(index, { unit: e.target.value })}
                />
              </div>
              <div className="lg:col-span-2 space-y-1">
                <Label className="text-xs">
                  {isPerMeterLine(line)
                    ? "Selling price (BDT/m)"
                    : isBatteryLine(line.specifications)
                      ? "Selling price (BDT/Pcs)"
                      : "Unit price (BDT)"}
                </Label>
                <Input
                  type="number"
                  min={0}
                  step="any"
                  value={line.unit_price}
                  disabled={!editable}
                  onChange={(e) =>
                    updateLine(index, { unit_price: parseFloat(e.target.value) || 0 })
                  }
                />
              </div>
              <div className="lg:col-span-2 space-y-1">
                <Label className="text-xs">Discount</Label>
                <Input
                  type="number"
                  min={0}
                  step="any"
                  value={line.discount_amount ?? 0}
                  disabled={!editable}
                  onChange={(e) =>
                    updateLine(index, { discount_amount: parseFloat(e.target.value) || 0 })
                  }
                />
              </div>
            </div>

            <div className="grid gap-3 lg:grid-cols-12">
              <div className="lg:col-span-8 space-y-1">
                <Label className="text-xs">Specifications (editable)</Label>
                <Textarea
                  rows={2}
                  placeholder={"brand: Longi\nmodel: Hi-MO 6\nwattage: 550W"}
                  value={specsToText(line.specifications)}
                  disabled={!editable}
                  onChange={(e) =>
                    updateLine(index, {
                      specifications: {
                        ...preservePricingSpecs(line.specifications),
                        ...(textToSpecs(e.target.value) ?? {}),
                      },
                    })
                  }
                />
              </div>
              {vatEnabled && (
                <div className="lg:col-span-2 space-y-1">
                  <Label className="text-xs">VAT % (line)</Label>
                  <Input
                    type="number"
                    min={0}
                    max={100}
                    value={line.vat_rate ?? defaultVatRate}
                    disabled={!editable}
                    onChange={(e) =>
                      updateLine(index, { vat_rate: parseFloat(e.target.value) || 0 })
                    }
                  />
                </div>
              )}
              <div className="lg:col-span-2 flex flex-col items-end justify-between gap-2">
                <div className="text-right">
                  <p className="text-xs text-muted-foreground">Line total</p>
                  <p className="font-semibold text-emerald-700">
                    {formatBdt(calcLineTotal(line, vatEnabled, vatInclusive))}
                  </p>
                </div>
                {editable && (
                  <div className="flex gap-1">
                    <Button size="icon" variant="ghost" type="button" onClick={() => moveLine(index, -1)}>
                      <ArrowUp className="h-4 w-4" />
                    </Button>
                    <Button size="icon" variant="ghost" type="button" onClick={() => moveLine(index, 1)}>
                      <ArrowDown className="h-4 w-4" />
                    </Button>
                    <Button size="icon" variant="ghost" type="button" onClick={() => removeLine(index)}>
                      <Trash2 className="h-4 w-4 text-red-500" />
                    </Button>
                  </div>
                )}
              </div>
            </div>

            {isPerWattTieredLine(line) && (
              <div className="rounded-md border border-emerald-200 bg-emerald-50/40 p-3 space-y-3">
                <div className="flex flex-wrap gap-4 text-xs">
                  <span>
                    <span className="text-muted-foreground">System capacity:</span>{" "}
                    <strong>{Number(line.specifications?.system_watts ?? 0).toLocaleString()} W</strong>
                  </span>
                  <span>
                    <span className="text-muted-foreground">Applied rate:</span>{" "}
                    <strong>{formatBdt(Number(line.specifications?.rate_per_watt ?? line.unit_price))} / W</strong>
                  </span>
                  <span className="text-muted-foreground">
                    Based on total panel quantity × panel wattage
                  </span>
                </div>
                {editable && (
                  <div className="space-y-2">
                    <Label className="text-xs">Per-watt pricing tiers (editable)</Label>
                    <div className="overflow-x-auto rounded border bg-background">
                      <table className="w-full text-xs">
                        <thead>
                          <tr className="border-b bg-muted/40 text-left">
                            <th className="px-2 py-1.5">Min W</th>
                            <th className="px-2 py-1.5">Max W</th>
                            <th className="px-2 py-1.5">Rate (BDT/W)</th>
                            <th className="px-2 py-1.5">Range</th>
                          </tr>
                        </thead>
                        <tbody>
                          {tiersFromSpecifications(line.specifications).map((tier, tierIndex) => (
                            <tr key={tierIndex} className="border-b last:border-0">
                              <td className="px-2 py-1">
                                <Input
                                  type="number"
                                  min={0}
                                  className="h-7"
                                  value={tier.min_watts}
                                  onChange={(e) =>
                                    updateInstallationTier(index, tierIndex, "min_watts", e.target.value)
                                  }
                                />
                              </td>
                              <td className="px-2 py-1">
                                <Input
                                  type="number"
                                  min={0}
                                  className="h-7"
                                  value={tier.max_watts ?? ""}
                                  placeholder="No max"
                                  onChange={(e) =>
                                    updateInstallationTier(index, tierIndex, "max_watts", e.target.value)
                                  }
                                />
                              </td>
                              <td className="px-2 py-1">
                                <Input
                                  type="number"
                                  min={0}
                                  step="any"
                                  className="h-7"
                                  value={tier.rate_per_watt}
                                  onChange={(e) =>
                                    updateInstallationTier(index, tierIndex, "rate_per_watt", e.target.value)
                                  }
                                />
                              </td>
                              <td className="px-2 py-1 text-muted-foreground">{formatTierRange(tier)}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </div>
                )}
              </div>
            )}

            {isSimplePerWattLine(line) && (
              <div className="rounded-md border border-emerald-200 bg-emerald-50/40 p-3">
                <div className="flex flex-wrap gap-4 text-xs">
                  <span>
                    <span className="text-muted-foreground">System size:</span>{" "}
                    <strong>{Number(line.specifications?.system_watts ?? 0).toLocaleString()} W</strong>
                  </span>
                  <span>
                    <span className="text-muted-foreground">Rate:</span>{" "}
                    <strong>{formatBdt(Number(line.specifications?.rate_per_watt ?? line.unit_price))}/Wp</strong>
                  </span>
                  <span>
                    <span className="text-muted-foreground">Line total:</span>{" "}
                    <strong>{formatBdt(calcLineTotal(line, vatEnabled, vatInclusive))}</strong>
                  </span>
                </div>
              </div>
            )}

            {isPerMeterLine(line) && (
              <div className="rounded-md border border-emerald-200 bg-emerald-50/40 p-3">
                <div className="flex flex-wrap gap-4 text-xs">
                  <span>
                    <span className="text-muted-foreground">Length:</span>{" "}
                    <strong>{Number(line.quantity || 0).toLocaleString()} m</strong>
                  </span>
                  <span>
                    <span className="text-muted-foreground">Rate:</span>{" "}
                    <strong>{formatBdt(line.unit_price || 0)}/m</strong>
                  </span>
                  <span>
                    <span className="text-muted-foreground">Calculation:</span>{" "}
                    <strong>
                      {Number(line.quantity || 0).toLocaleString()}m × {formatBdt(line.unit_price || 0)}/m ={" "}
                      {formatBdt(calcLineTotal(line, vatEnabled, vatInclusive))}
                    </strong>
                  </span>
                </div>
              </div>
            )}

            {line.product_id && (
              <p className="text-xs text-emerald-700">
                Linked to inventory #{line.product_id}
                {editable && (
                  <button
                    type="button"
                    className="ml-2 underline"
                    onClick={() => updateLine(index, { product_id: null, item_type: "custom" })}
                  >
                    Unlink
                  </button>
                )}
              </p>
            )}
          </div>
        ))}

        {lines.length === 0 && (
          <p className="text-sm text-muted-foreground text-center py-6">
            No line items yet. Search inventory products above or add a custom item.
          </p>
        )}
      </div>

      {lines.length > 0 && (
        <div className="flex justify-end rounded-lg border bg-emerald-50/50 px-4 py-2 text-sm">
          <span className="text-muted-foreground mr-2">Estimated lines total:</span>
          <span className="font-bold text-emerald-800">{formatBdt(estimatedTotal)}</span>
          <span className="ml-2 text-xs text-muted-foreground">(final totals calculated on save)</span>
        </div>
      )}
    </div>
  );
}
