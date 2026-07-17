import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import type { Product, ProductCategory } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";

export const INVERTER_TYPES = ["Ongrid", "Hybrid", "Offgrid"] as const;
export const HYBRID_VOLTAGE_OPTIONS = [
  { value: "hybrid-low-voltage", label: "Low Voltage" },
  { value: "hybrid-high-voltage", label: "High Voltage" },
] as const;

export const INVERTER_CONDITIONAL_FIELDS = ["battery_input_voltage_v", "backup_power_capacity_kw"] as const;

export const INVERTER_SPEC_KEYS = [
  "inverter_type",
  "hybrid_voltage_level",
  "model",
  "brand",
  "origin",
  "capacity_kw",
  "mppt_count",
  "strings_per_inverter",
  "max_dc_input_current_per_mppt_a",
  "max_output_current_a",
  "max_input_voltage_v",
  "rated_input_voltage_v",
  "mppt_voltage_range",
  "output_voltage_v",
  "ip_rating",
  "communication",
  "battery_input_voltage_v",
  "backup_power_capacity_kw",
] as const;

export const INVERTER_SUMMARY_KEYS = [
  "inverter_type",
  "hybrid_voltage_level",
  "brand",
  "model",
  "capacity_kw",
  "mppt_count",
  "ip_rating",
] as const;

export function isInverterCategory(category?: ProductCategory | null): boolean {
  return (
    category?.code === "INV" ||
    category?.slug === "inverter" ||
    category?.solar_category === "inverter"
  );
}

export function findInverterCategory(categories: ProductCategory[]): ProductCategory | undefined {
  return categories.find((category) => isInverterCategory(category));
}

export function showsInverterBatteryFields(inverterType?: string | null): boolean {
  return inverterType === "Hybrid" || inverterType === "Offgrid";
}

export function showsHybridVoltageField(inverterType?: string | null): boolean {
  return inverterType === "Hybrid";
}

export function mergeLegacyInverterSpecs(specs: Record<string, unknown>): Record<string, unknown> {
  const merged = { ...specs };
  if (merged.mppt_count == null && merged.mppt_trackers != null) {
    merged.mppt_count = merged.mppt_trackers;
  }
  if (merged.max_input_voltage_v == null && merged.max_dc_input != null) {
    merged.max_input_voltage_v = merged.max_dc_input;
  }
  return merged;
}

export function isInverterProduct(product: Product): boolean {
  if (isInverterCategory(product.category)) return true;
  const specs = mergeLegacyInverterSpecs(product.specifications ?? {});
  return specs.inverter_type != null && specs.inverter_type !== "";
}

export function isInverterLine(specifications?: Record<string, unknown> | null): boolean {
  if (!specifications) return false;
  if (specifications._solar_category === "inverter") return true;
  const specs = mergeLegacyInverterSpecs(specifications);
  if (specs.inverter_type != null && specs.inverter_type !== "") return true;
  return ["brand", "model", "capacity_kw", "mppt_count", "ip_rating"].some(
    (key) => specs[key] != null && specs[key] !== ""
  );
}

export function filterInverterFieldsByType(
  fields: FormFieldDef[],
  inverterType: string
): FormFieldDef[] {
  if (showsInverterBatteryFields(inverterType) && showsHybridVoltageField(inverterType)) {
    return fields;
  }

  return fields.filter((field) => {
    if (!showsInverterBatteryFields(inverterType) && INVERTER_CONDITIONAL_FIELDS.includes(field.name as typeof INVERTER_CONDITIONAL_FIELDS[number])) {
      return false;
    }
    if (!showsHybridVoltageField(inverterType) && field.name === "hybrid_voltage_level") {
      return false;
    }
    return true;
  });
}

export function buildInverterProductFormFields(options: { includeCostFields?: boolean } = {}): FormFieldDef[] {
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
      name: "inverter_type",
      label: "Type",
      type: "select",
      required: true,
      options: INVERTER_TYPES.map((value) => ({ value, label: value })),
    },
    {
      name: "hybrid_voltage_level",
      label: "Hybrid voltage type",
      type: "select",
      required: true,
      options: HYBRID_VOLTAGE_OPTIONS.map((option) => ({ value: option.value, label: option.label })),
    },
    { name: "model", label: "Model", type: "text", required: true, colSpan: 2 },
    { name: "brand", label: "Brand", type: "text", required: true },
    { name: "origin", label: "Origin", type: "text" },
    { name: "capacity_kw", label: "Capacity (kW)", type: "number", step: "0.01", required: true },
    { name: "mppt_count", label: "Number of MPPTs (Nos)", type: "number", step: "1" },
    { name: "strings_per_inverter", label: "Total number of strings per inverter (Nos)", type: "number", step: "1" },
    {
      name: "max_dc_input_current_per_mppt_a",
      label: "Max DC input current per MPPT (A)",
      type: "number",
      step: "0.01",
    },
    { name: "max_output_current_a", label: "Max output current (A)", type: "number", step: "0.01" },
    { name: "max_input_voltage_v", label: "Max input voltage (V)", type: "number", step: "0.01" },
    { name: "rated_input_voltage_v", label: "Rated input voltage (V)", type: "number", step: "0.01" },
    { name: "mppt_voltage_range", label: "MPPT voltage range (V)", type: "text", colSpan: 2 },
    { name: "output_voltage_v", label: "Output voltage (V)", type: "number", step: "0.01" },
    { name: "ip_rating", label: "IP rating", type: "text" },
    { name: "communication", label: "Communication", type: "text", colSpan: 2 },
    {
      name: "battery_input_voltage_v",
      label: "Battery input voltage (V)",
      type: "number",
      step: "0.01",
    },
    {
      name: "backup_power_capacity_kw",
      label: "Backup power capacity (kW)",
      type: "number",
      step: "0.01",
    },
    { name: "standard_cost", label: "Cost price (BDT/Pcs)", type: "number", step: "0.01", required: true },
    { name: "selling_price", label: "Selling price (BDT/Pcs)", type: "number", step: "0.01", required: true },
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

export function inverterProductToFormValues(product: Product): Record<string, unknown> {
  const specs = mergeLegacyInverterSpecs(product.specifications ?? {});

  return {
    name: product.name,
    sku: product.sku ?? "",
    category_id: product.category_id ? String(product.category_id) : "",
    inverter_type: specs.inverter_type ?? "Ongrid",
    hybrid_voltage_level: specs.hybrid_voltage_level ?? "",
    model: specs.model ?? product.model ?? "",
    brand: specs.brand ?? product.brand ?? "",
    origin: specs.origin ?? "",
    capacity_kw: specs.capacity_kw ?? product.capacity ?? "",
    mppt_count: specs.mppt_count ?? "",
    strings_per_inverter: specs.strings_per_inverter ?? "",
    max_dc_input_current_per_mppt_a: specs.max_dc_input_current_per_mppt_a ?? "",
    max_output_current_a: specs.max_output_current_a ?? "",
    max_input_voltage_v: specs.max_input_voltage_v ?? product.voltage ?? "",
    rated_input_voltage_v: specs.rated_input_voltage_v ?? "",
    mppt_voltage_range: specs.mppt_voltage_range ?? "",
    output_voltage_v: specs.output_voltage_v ?? "",
    ip_rating: specs.ip_rating ?? "",
    communication: specs.communication ?? "",
    battery_input_voltage_v: specs.battery_input_voltage_v ?? "",
    backup_power_capacity_kw: specs.backup_power_capacity_kw ?? "",
    standard_cost: product.standard_cost,
    selling_price: product.selling_price,
    vat_rate: product.vat_rate,
    description: product.description ?? "",
    reorder_level: product.reorder_level,
    minimum_stock: product.minimum_stock,
    track_serial: product.track_serial ?? true,
    track_batch: product.track_batch ?? false,
    is_active: product.is_active ?? true,
  };
}

export function inverterFormValuesToProductPayload(values: Record<string, unknown>): Record<string, unknown> {
  const inverterType = String(values.inverter_type ?? "Ongrid");
  const specs: Record<string, unknown> = { _solar_category: "inverter" };

  for (const key of INVERTER_SPEC_KEYS) {
    if (!showsInverterBatteryFields(inverterType) && INVERTER_CONDITIONAL_FIELDS.includes(key as typeof INVERTER_CONDITIONAL_FIELDS[number])) {
      continue;
    }
    if (!showsHybridVoltageField(inverterType) && key === "hybrid_voltage_level") {
      continue;
    }
    if (values[key] != null && values[key] !== "") {
      specs[key] = values[key];
    }
  }

  const payload: Record<string, unknown> = {
    name: values.name,
    sku: values.sku,
    category_id: values.category_id ? Number(values.category_id) : null,
    brand: values.brand,
    model: values.model,
    description: values.description,
    unit: "pcs",
    pricing_method: "fixed_quantity",
    capacity: values.capacity_kw,
    standard_cost: values.standard_cost,
    selling_price: values.selling_price,
    vat_rate: values.vat_rate,
    reorder_level: values.reorder_level,
    minimum_stock: values.minimum_stock,
    track_serial: values.track_serial ?? true,
    track_batch: values.track_batch ?? false,
    is_active: values.is_active ?? true,
    specifications: specs,
  };

  for (const key of INVERTER_SPEC_KEYS) {
    if (!showsHybridVoltageField(inverterType) && key === "hybrid_voltage_level") {
      payload[key] = "";
      continue;
    }
    payload[key] = values[key];
  }

  return payload;
}

export function inverterSpecsForQuotationLine(product: Product): Record<string, string | number> {
  const specs = mergeLegacyInverterSpecs(product.specifications ?? {});
  const output: Record<string, string | number> = {
    _solar_category: "inverter",
  };
  const inverterType = String(specs.inverter_type ?? "Ongrid");

  for (const key of INVERTER_SPEC_KEYS) {
    if (!showsInverterBatteryFields(inverterType) && INVERTER_CONDITIONAL_FIELDS.includes(key as typeof INVERTER_CONDITIONAL_FIELDS[number])) {
      continue;
    }
    if (!showsHybridVoltageField(inverterType) && key === "hybrid_voltage_level") {
      continue;
    }
    const value = specs[key];
    if (value == null || value === "") continue;
    output[key] = typeof value === "number" ? value : String(value);
  }

  if (product.description) {
    output.description = product.description;
  }

  return output;
}

export function buildInverterLineFromProduct(
  product: Product,
  defaultVatRate: number,
  vatEnabled: boolean
): QuotationLine {
  return {
    product_id: product.id,
    description: product.name,
    specifications: inverterSpecsForQuotationLine(product),
    quantity: 1,
    unit: product.unit ?? "pcs",
    unit_price: product.selling_price,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}

export const INVERTER_SPEC_LABELS: Record<string, string> = {
  inverter_type: "Type",
  hybrid_voltage_level: "Hybrid Voltage Type",
  model: "Model",
  brand: "Brand",
  origin: "Origin",
  capacity_kw: "Capacity",
  mppt_count: "Number of MPPTs",
  strings_per_inverter: "Total number of strings",
  max_dc_input_current_per_mppt_a: "Max DC input current per MPPT",
  max_output_current_a: "Max output current",
  max_input_voltage_v: "Max input voltage",
  rated_input_voltage_v: "Rated input voltage",
  mppt_voltage_range: "MPPT voltage range",
  output_voltage_v: "Output voltage",
  ip_rating: "IP rating",
  communication: "Communication",
  battery_input_voltage_v: "Battery input voltage",
  backup_power_capacity_kw: "Backup power capacity",
};

export function formatInverterSpecValue(key: string, value: unknown): string {
  if (value == null || value === "") return "—";
  if (key === "hybrid_voltage_level") {
    if (value === "hybrid-low-voltage") return "Low Voltage";
    if (value === "hybrid-high-voltage") return "High Voltage";
  }
  if (key === "capacity_kw" || key === "backup_power_capacity_kw") return `${value} kW`;
  if (key === "max_dc_input_current_per_mppt_a" || key === "max_output_current_a") return `${value} A`;
  if (
    key === "max_input_voltage_v" ||
    key === "rated_input_voltage_v" ||
    key === "output_voltage_v" ||
    key === "battery_input_voltage_v"
  ) {
    return `${value} V`;
  }
  if (key === "mppt_voltage_range") {
    const text = String(value);
    return text.toLowerCase().endsWith("v") ? text : `${text} V`;
  }
  if (key === "mppt_count" || key === "strings_per_inverter") return `${value} Nos`;
  return String(value);
}
