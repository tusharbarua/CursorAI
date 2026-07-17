import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import type { Product, ProductCategory } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";
import { enrichPanelLineSpecs } from "@/lib/installation-pricing";

export const PANEL_SPEC_KEYS = [
  "brand",
  "model",
  "origin",
  "voc_v",
  "isc_a",
  "vmp_v",
  "imp_a",
  "dimension",
  "weight_kg",
  "number_of_cells",
  "efficiency_percent",
] as const;

export const PANEL_SUMMARY_KEYS = [
  "brand",
  "model",
  "voc_v",
  "isc_a",
  "efficiency_percent",
] as const;

export function isPanelCategory(category?: ProductCategory | null): boolean {
  return (
    category?.code === "PNL" ||
    category?.slug === "solar-module" ||
    category?.solar_category === "panel"
  );
}

export function findPanelCategory(categories: ProductCategory[]): ProductCategory | undefined {
  return categories.find((category) => isPanelCategory(category));
}

export function mergeLegacyPanelSpecs(specs: Record<string, unknown>): Record<string, unknown> {
  const merged = { ...specs };

  if (merged.dimension == null && merged.dimensions != null) {
    merged.dimension = merged.dimensions;
  }

  const legacyMap: Array<[string, string]> = [
    ["voc", "voc_v"],
    ["isc", "isc_a"],
    ["vmp", "vmp_v"],
    ["imp", "imp_a"],
  ];

  for (const [legacy, modern] of legacyMap) {
    if (merged[modern] == null && merged[legacy] != null) {
      merged[modern] = parseNumericSpec(merged[legacy]);
    }
  }

  if (merged.efficiency_percent == null && merged.efficiency != null) {
    merged.efficiency_percent = parseNumericSpec(merged.efficiency);
  }

  return merged;
}

function parseNumericSpec(value: unknown): number | string {
  if (typeof value === "number") return value;
  const numeric = String(value).replace(/[^0-9.]/g, "");
  return numeric ? Number(numeric) : String(value);
}

export function isPanelProduct(product: Product): boolean {
  return isPanelCategory(product.category);
}

export function isPanelLine(specifications?: Record<string, unknown> | null): boolean {
  if (!specifications) return false;
  if (specifications._solar_category === "panel") return true;
  if (specifications._panel_wattage != null && specifications._panel_wattage !== "") return true;
  const specs = mergeLegacyPanelSpecs(specifications);
  return ["brand", "model", "voc_v", "isc_a", "efficiency_percent"].some(
    (key) => specs[key] != null && specs[key] !== ""
  );
}

export function buildPanelProductFormFields(options: { includeCostFields?: boolean } = {}): FormFieldDef[] {
  const includeCostFields = options.includeCostFields ?? true;
  const fields: FormFieldDef[] = [
    { name: "name", label: "Product name", type: "text", required: true, colSpan: 2 },
    { name: "sku", label: "SKU", type: "text" },
    {
      name: "category_id",
      label: "Category",
      type: "select",
      required: true,
      options: [],
    },
    { name: "model", label: "Model", type: "text", required: true, colSpan: 2 },
    { name: "brand", label: "Brand", type: "text", required: true },
    { name: "origin", label: "Origin", type: "text" },
    { name: "wattage", label: "Wattage (W)", type: "number", step: "0.01", required: true },
    { name: "voc_v", label: "Voc (V)", type: "number", step: "0.01" },
    { name: "isc_a", label: "Isc (A)", type: "number", step: "0.01" },
    { name: "vmp_v", label: "Vmp (V)", type: "number", step: "0.01" },
    { name: "imp_a", label: "Imp (A)", type: "number", step: "0.01" },
    {
      name: "dimension",
      label: "Dimension (L × W × H mm)",
      type: "text",
      colSpan: 2,
      placeholder: "2384 × 1303 × 35 mm",
    },
    { name: "weight_kg", label: "Weight (kg)", type: "number", step: "0.01" },
    { name: "number_of_cells", label: "Number of cells (Nos)", type: "number", step: "1" },
    { name: "efficiency_percent", label: "Efficiency (%)", type: "number", step: "0.01" },
    {
      name: "pricing_method",
      label: "Pricing method",
      type: "select",
      options: [
        { value: "fixed_quantity", label: "Fixed quantity" },
        { value: "per_watt", label: "Per watt (BDT/Wp)" },
      ],
    },
    { name: "standard_cost", label: "Cost price (BDT/Pcs)", type: "number", step: "0.01", required: true },
    { name: "selling_price", label: "Selling price (BDT/Pcs or BDT/Wp)", type: "number", step: "0.01", required: true },
    { name: "vat_rate", label: "VAT rate (%)", type: "number", step: "0.01" },
    { name: "description", label: "Description", type: "textarea", colSpan: 2 },
    { name: "reorder_level", label: "Reorder level", type: "number", step: "0.01" },
    { name: "minimum_stock", label: "Minimum stock", type: "number", step: "0.01" },
    { name: "track_serial", label: "Track serial numbers", type: "checkbox" },
    { name: "track_batch", label: "Track batches", type: "checkbox" },
    { name: "is_active", label: "Active", type: "checkbox" },
  ];

  return includeCostFields ? fields : fields.filter((field) => field.name !== "standard_cost");
}

export function panelProductToFormValues(product: Product): Record<string, unknown> {
  const specs = mergeLegacyPanelSpecs(product.specifications ?? {});

  return {
    name: product.name,
    sku: product.sku ?? "",
    category_id: product.category_id ? String(product.category_id) : "",
    model: specs.model ?? product.model ?? "",
    brand: specs.brand ?? product.brand ?? "",
    origin: specs.origin ?? "",
    wattage: product.wattage ?? "",
    voc_v: specs.voc_v ?? "",
    isc_a: specs.isc_a ?? "",
    vmp_v: specs.vmp_v ?? "",
    imp_a: specs.imp_a ?? "",
    dimension: specs.dimension ?? "",
    weight_kg: specs.weight_kg ?? "",
    number_of_cells: specs.number_of_cells ?? "",
    efficiency_percent: specs.efficiency_percent ?? "",
    pricing_method: product.pricing_method ?? "fixed_quantity",
    standard_cost: product.standard_cost,
    selling_price: product.selling_price,
    vat_rate: product.vat_rate,
    description: product.description ?? "",
    reorder_level: product.reorder_level,
    minimum_stock: product.minimum_stock,
    track_serial: product.track_serial ?? false,
    track_batch: product.track_batch ?? true,
    is_active: product.is_active ?? true,
  };
}

export function panelFormValuesToProductPayload(values: Record<string, unknown>): Record<string, unknown> {
  const specs: Record<string, unknown> = {};

  for (const key of PANEL_SPEC_KEYS) {
    if (values[key] != null && values[key] !== "") {
      specs[key] = values[key];
    }
  }

  return {
    name: values.name,
    sku: values.sku,
    category_id: values.category_id ? Number(values.category_id) : null,
    brand: values.brand,
    model: values.model,
    wattage: values.wattage,
    description: values.description,
    unit: "pcs",
    pricing_method: values.pricing_method ?? "fixed_quantity",
    standard_cost: values.standard_cost,
    selling_price: values.selling_price,
    vat_rate: values.vat_rate,
    reorder_level: values.reorder_level,
    minimum_stock: values.minimum_stock,
    track_serial: values.track_serial ?? false,
    track_batch: values.track_batch ?? true,
    is_active: values.is_active ?? true,
    specifications: specs,
    ...Object.fromEntries(PANEL_SPEC_KEYS.map((key) => [key, values[key]])),
  };
}

export function panelSpecsForQuotationLine(product: Product): Record<string, string | number> {
  const specs = mergeLegacyPanelSpecs(product.specifications ?? {});
  const output: Record<string, string | number> = {};

  if (product.brand) output.brand = product.brand;
  if (product.model) output.model = product.model;

  for (const key of PANEL_SPEC_KEYS) {
    const value = specs[key] ?? (key === "brand" ? product.brand : key === "model" ? product.model : null);
    if (value == null || value === "") continue;
    output[key] = typeof value === "number" ? value : String(value);
  }

  if (product.description) {
    output.description = product.description;
  }

  return enrichPanelLineSpecs(product, output);
}

export function buildPanelLineFromProduct(
  product: Product,
  defaultVatRate: number,
  vatEnabled: boolean
): QuotationLine {
  return {
    product_id: product.id,
    description: product.name,
    specifications: panelSpecsForQuotationLine(product),
    quantity: 1,
    unit: product.unit ?? "pcs",
    unit_price: product.selling_price,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}

export const PANEL_SPEC_LABELS: Record<string, string> = {
  brand: "Brand",
  model: "Model",
  origin: "Origin",
  voc_v: "Voc",
  isc_a: "Isc",
  vmp_v: "Vmp",
  imp_a: "Imp",
  dimension: "Dimension",
  weight_kg: "Weight",
  number_of_cells: "Number of cells",
  efficiency_percent: "Efficiency",
};

export function formatPanelSpecValue(key: string, value: unknown): string {
  if (value == null || value === "") return "—";
  if (key === "voc_v" || key === "vmp_v") return `${value} V`;
  if (key === "isc_a" || key === "imp_a") return `${value} A`;
  if (key === "weight_kg") return `${value} kg`;
  if (key === "efficiency_percent") return `${value} %`;
  if (key === "number_of_cells") return `${value} Nos`;
  return String(value);
}

export function formatPanelWattage(product: Product): string {
  return product.wattage != null ? `${product.wattage} W` : "—";
}
