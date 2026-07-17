import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import type { Product, ProductCategory } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";

export const BATTERY_QUOTATION_UNIT = "Pcs";
export const BATTERY_PRODUCT_UNIT = "pcs";

export const BATTERY_TYPES = ["LiFePO4", "Lead Acid"];
export const VOLTAGE_LEVEL_TYPES = ["High Voltage", "Low Voltage"];

export const BATTERY_SPEC_KEYS = [
  "battery_type",
  "voltage_level_type",
  "voltage_v",
  "stored_energy_kwh",
  "usable_energy_kwh",
  "max_charge_discharge_rate_c",
  "recommended_charge_discharge_rate_c",
  "max_charge_current_a",
  "max_discharge_current_a",
  "dod_percent",
  "unit_pack_size_kwh",
  "number_of_packs",
  "eol",
  "life_cycle_cycles",
  "warranty",
  "model_number",
  "manufacturer",
  "origin",
] as const;

export function isBatteryCategory(category?: ProductCategory | null): boolean {
  return (
    category?.code === "BAT" ||
    category?.slug === "battery-ess" ||
    category?.solar_category === "battery"
  );
}

export function findBatteryCategory(categories: ProductCategory[]): ProductCategory | undefined {
  return categories.find((category) => isBatteryCategory(category));
}

export function isBatteryProduct(product: Product): boolean {
  if (isBatteryCategory(product.category)) return true;
  const specs = product.specifications ?? {};
  return specs.battery_type != null && specs.battery_type !== "";
}

export function isBatteryLine(specifications?: Record<string, unknown> | null): boolean {
  if (!specifications) return false;
  if (specifications._solar_category === "battery") return true;
  return specifications.battery_type != null && specifications.battery_type !== "";
}

export function buildBatteryProductFormFields(options: { includeCostFields?: boolean } = {}): FormFieldDef[] {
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
      name: "battery_type",
      label: "Battery type",
      type: "select",
      required: true,
      options: BATTERY_TYPES.map((value) => ({ value, label: value })),
    },
    {
      name: "voltage_level_type",
      label: "Voltage level type",
      type: "select",
      required: true,
      options: VOLTAGE_LEVEL_TYPES.map((value) => ({ value, label: value })),
    },
    { name: "voltage_v", label: "Voltage (V)", type: "number", step: "1", required: true },
    {
      name: "stored_energy_kwh",
      label: "Stored energy capacity (kWh)",
      type: "number",
      step: "0.01",
      required: true,
    },
    {
      name: "usable_energy_kwh",
      label: "Usable energy (kWh)",
      type: "number",
      step: "0.01",
      required: true,
    },
    {
      name: "max_charge_discharge_rate_c",
      label: "Max charge/discharge rate (C)",
      type: "number",
      step: "0.01",
    },
    {
      name: "recommended_charge_discharge_rate_c",
      label: "Recommended charge/discharge rate (C)",
      type: "number",
      step: "0.01",
    },
    { name: "max_charge_current_a", label: "Max charge current (A)", type: "number", step: "0.01" },
    { name: "max_discharge_current_a", label: "Max discharge current (A)", type: "number", step: "0.01" },
    { name: "dod_percent", label: "DoD (%)", type: "number", step: "0.01" },
    { name: "unit_pack_size_kwh", label: "Unit pack size (kWh)", type: "number", step: "0.01" },
    { name: "number_of_packs", label: "Number of packs", type: "number", step: "1" },
    { name: "eol", label: "EoL", type: "text", colSpan: 2 },
    { name: "life_cycle_cycles", label: "Life cycle (cycles)", type: "number", step: "1" },
    { name: "warranty", label: "Warranty", type: "text", colSpan: 2 },
    { name: "model_number", label: "Model number", type: "text" },
    { name: "manufacturer", label: "Manufacturer", type: "text", required: true },
    { name: "origin", label: "Origin", type: "text" },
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

export function batteryProductToFormValues(product: Product): Record<string, unknown> {
  const specs = product.specifications ?? {};
  return {
    name: product.name,
    sku: product.sku ?? "",
    category_id: product.category_id ? String(product.category_id) : "",
    battery_type: specs.battery_type ?? "LiFePO4",
    voltage_level_type: specs.voltage_level_type ?? "Low Voltage",
    voltage_v: specs.voltage_v ?? product.voltage ?? "",
    stored_energy_kwh: specs.stored_energy_kwh ?? product.capacity ?? "",
    usable_energy_kwh: specs.usable_energy_kwh ?? "",
    max_charge_discharge_rate_c: specs.max_charge_discharge_rate_c ?? "",
    recommended_charge_discharge_rate_c: specs.recommended_charge_discharge_rate_c ?? "",
    max_charge_current_a: specs.max_charge_current_a ?? "",
    max_discharge_current_a: specs.max_discharge_current_a ?? "",
    dod_percent: specs.dod_percent ?? "",
    unit_pack_size_kwh: specs.unit_pack_size_kwh ?? "",
    number_of_packs: specs.number_of_packs ?? "",
    eol: specs.eol ?? "",
    life_cycle_cycles: specs.life_cycle_cycles ?? "",
    warranty: specs.warranty ?? (product.warranty_months ? `${product.warranty_months} months` : ""),
    model_number: specs.model_number ?? product.model ?? "",
    manufacturer: specs.manufacturer ?? product.brand ?? "",
    origin: specs.origin ?? "",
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

export function batteryFormValuesToProductPayload(values: Record<string, unknown>): Record<string, unknown> {
  const specs: Record<string, unknown> = {};
  for (const key of BATTERY_SPEC_KEYS) {
    if (values[key] != null && values[key] !== "") {
      specs[key] = values[key];
    }
  }

  const payload: Record<string, unknown> = {
    name: values.name,
    sku: values.sku,
    category_id: values.category_id ? Number(values.category_id) : null,
    description: values.description,
    unit: BATTERY_PRODUCT_UNIT,
    pricing_method: "fixed_quantity",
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

  for (const key of BATTERY_SPEC_KEYS) {
    payload[key] = values[key];
  }

  return payload;
}

export function batterySpecsForQuotationLine(product: Product): Record<string, string | number> {
  const specs = product.specifications ?? {};
  const output: Record<string, string | number> = {
    _solar_category: "battery",
  };

  for (const key of BATTERY_SPEC_KEYS) {
    const value = specs[key];
    if (value == null || value === "") continue;
    output[key] = typeof value === "number" ? value : String(value);
  }

  if (product.description) {
    output.description = product.description;
  }

  return output;
}

export function buildBatteryLineFromProduct(
  product: Product,
  defaultVatRate: number,
  vatEnabled: boolean
): QuotationLine {
  return {
    product_id: product.id,
    description: product.name,
    specifications: batterySpecsForQuotationLine(product),
    quantity: 1,
    unit: BATTERY_QUOTATION_UNIT,
    unit_price: product.selling_price,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}

export const BATTERY_SPEC_LABELS: Record<string, string> = {
  battery_type: "Battery type",
  voltage_level_type: "Voltage level",
  voltage_v: "Voltage",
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
  manufacturer: "Manufacturer",
  origin: "Origin",
};

export function formatBatterySpecValue(key: string, value: unknown): string {
  if (value == null || value === "") return "—";
  if (key === "voltage_v") return `${value} V`;
  if (key === "stored_energy_kwh" || key === "usable_energy_kwh" || key === "unit_pack_size_kwh") {
    return `${value} kWh`;
  }
  if (key === "max_charge_discharge_rate_c" || key === "recommended_charge_discharge_rate_c") {
    return `${value} C`;
  }
  if (key === "max_charge_current_a" || key === "max_discharge_current_a") return `${value} A`;
  if (key === "dod_percent") return `${value} %`;
  if (key === "life_cycle_cycles") return `${value} Cycles`;
  return String(value);
}
