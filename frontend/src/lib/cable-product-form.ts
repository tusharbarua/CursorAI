import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import type { Product, ProductCategory } from "@/types/inventory";
import { PRICING_METHOD_PER_METER } from "@/lib/per-meter-pricing";

export const CABLE_CROSS_SECTIONS = [
  "4", "6", "10", "16", "25", "35", "50", "70", "95", "120", "150", "185", "240", "300",
];

export const CABLE_TYPES = ["DC-H1Z2Z2", "NYY", "BYA", "BYM", "BYA-Green", "BAT Cable"];

export function isCableCategory(category?: ProductCategory | null): boolean {
  return (
    category?.code === "CBL" ||
    category?.slug === "dc-ac-cable" ||
    category?.solar_category === "cable"
  );
}

export function findCableCategory(categories: ProductCategory[]): ProductCategory | undefined {
  return categories.find((category) => isCableCategory(category));
}

export function suggestedCableName(values: Record<string, unknown>): string {
  const category = String(values.cable_category ?? "DC").toUpperCase();
  const section = String(values.cross_section_mm2 ?? "").trim();
  if (!section) return `${category} Cable`;
  return `${category} Cable 1x${section}mm²`;
}

export function buildCableProductFormFields(options: { includeCostFields?: boolean } = {}): FormFieldDef[] {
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
    {
      name: "cable_category",
      label: "Cable category",
      type: "select",
      required: true,
      options: [
        { value: "DC", label: "DC" },
        { value: "AC", label: "AC" },
      ],
    },
    { name: "voltage_v", label: "Voltage (V)", type: "number", step: "1", required: true },
    {
      name: "cross_section_mm2",
      label: "Cross section (mm²)",
      type: "select",
      required: true,
      options: CABLE_CROSS_SECTIONS.map((value) => ({ value, label: `${value} mm²` })),
    },
    {
      name: "ampere_rating_a",
      label: "Ampere rating (@30°C) (A)",
      type: "number",
      step: "0.01",
      required: true,
    },
    {
      name: "cable_type",
      label: "Cable type",
      type: "select",
      required: true,
      options: CABLE_TYPES.map((value) => ({ value, label: value })),
    },
    { name: "manufacturer", label: "Manufacturer", type: "text", required: true, colSpan: 2 },
    { name: "standard_cost", label: "Cost price (BDT/m)", type: "number", step: "0.01", required: true },
    { name: "selling_price", label: "Selling price (BDT/m)", type: "number", step: "0.01", required: true },
    { name: "vat_rate", label: "VAT rate (%)", type: "number", step: "0.01" },
    { name: "description", label: "Description", type: "textarea", colSpan: 2 },
    { name: "reorder_level", label: "Reorder level", type: "number", step: "0.01" },
    { name: "minimum_stock", label: "Minimum stock", type: "number", step: "0.01" },
    { name: "track_batch", label: "Track batches", type: "checkbox" },
    { name: "is_active", label: "Active", type: "checkbox" },
  ];

  return includeCostFields ? fields : fields.filter((field) => field.name !== "standard_cost");
}

export function cableProductToFormValues(product: Product): Record<string, unknown> {
  const specs = product.specifications ?? {};
  return {
    name: product.name,
    sku: product.sku ?? "",
    category_id: product.category_id ? String(product.category_id) : "",
    cable_category: specs.cable_category ?? "DC",
    voltage_v: specs.voltage_v ?? "",
    cross_section_mm2: specs.cross_section_mm2 ?? "",
    ampere_rating_a: specs.ampere_rating_a ?? "",
    cable_type: specs.cable_type ?? "",
    manufacturer: specs.manufacturer ?? "",
    standard_cost: product.standard_cost,
    selling_price: product.selling_price,
    vat_rate: product.vat_rate,
    description: product.description ?? "",
    reorder_level: product.reorder_level,
    minimum_stock: product.minimum_stock,
    track_batch: product.track_batch ?? true,
    is_active: product.is_active ?? true,
  };
}

export function cableFormValuesToProductPayload(values: Record<string, unknown>): Record<string, unknown> {
  const specs = {
    cable_category: values.cable_category,
    voltage_v: values.voltage_v,
    cross_section_mm2: values.cross_section_mm2,
    ampere_rating_a: values.ampere_rating_a,
    cable_type: values.cable_type,
    manufacturer: values.manufacturer,
  };

  return {
    name: values.name || suggestedCableName(values),
    sku: values.sku,
    category_id: values.category_id ? Number(values.category_id) : null,
    description: values.description,
    unit: "m",
    pricing_method: PRICING_METHOD_PER_METER,
    standard_cost: values.standard_cost,
    selling_price: values.selling_price,
    vat_rate: values.vat_rate,
    reorder_level: values.reorder_level,
    minimum_stock: values.minimum_stock,
    track_batch: values.track_batch ?? true,
    is_active: values.is_active ?? true,
    cable_category: values.cable_category,
    voltage_v: values.voltage_v,
    cross_section_mm2: values.cross_section_mm2,
    ampere_rating_a: values.ampere_rating_a,
    cable_type: values.cable_type,
    manufacturer: values.manufacturer,
    specifications: specs,
  };
}

export function cableSpecsForQuotationLine(product: Product): Record<string, string | number> {
  const specs = product.specifications ?? {};
  const output: Record<string, string | number> = {
    pricing_method: PRICING_METHOD_PER_METER,
  };

  for (const key of [
    "cable_category",
    "voltage_v",
    "cross_section_mm2",
    "ampere_rating_a",
    "cable_type",
    "manufacturer",
  ]) {
    const value = specs[key];
    if (value != null && value !== "") {
      output[key] = typeof value === "number" ? value : String(value);
    }
  }

  if (product.description) {
    output.description = product.description;
  }

  return output;
}
