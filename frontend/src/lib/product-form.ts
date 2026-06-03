import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import type { Product, ProductCategory } from "@/types/inventory";
import type { ChartOfAccount } from "@/types/api";
import type { Supplier } from "@/types/crm";

export interface ProductFormLookups {
  categories: ProductCategory[];
  suppliers?: Supplier[];
  inventoryAccounts?: ChartOfAccount[];
}

export function specsToText(specs?: Record<string, unknown> | null): string {
  if (!specs) return "";
  return Object.entries(specs)
    .map(([key, value]) => {
      const label = key.replace(/_/g, " ").replace(/\b\w/g, (c) => c.toUpperCase());
      return `${label}: ${String(value)}`;
    })
    .join("\n");
}

export function textToSpecs(text: string): Record<string, string> | undefined {
  const trimmed = text.trim();
  if (!trimmed) return undefined;

  const specs: Record<string, string> = {};
  trimmed.split("\n").forEach((line) => {
    const idx = line.indexOf(":");
    if (idx <= 0) return;
    const label = line.slice(0, idx).trim();
    const value = line.slice(idx + 1).trim();
    if (!value) return;
    const key = label.toLowerCase().replace(/\s+/g, "_");
    specs[key] = value;
  });

  return Object.keys(specs).length ? specs : undefined;
}

export function buildProductFormFields(
  lookups: ProductFormLookups,
  options: { full?: boolean; includeCostFields?: boolean } = {}
): FormFieldDef[] {
  const { categories, suppliers = [], inventoryAccounts = [] } = lookups;
  const full = options.full ?? false;
  const includeCostFields = options.includeCostFields ?? true;

  const fields: FormFieldDef[] = [
    { name: "name", label: "Product name", type: "text", required: true, colSpan: 2 },
    { name: "sku", label: "SKU", type: "text" },
    {
      name: "category_id",
      label: "Category",
      type: "select",
      options: categories.map((c) => ({ value: String(c.id), label: c.name })),
    },
    { name: "brand", label: "Brand", type: "text" },
    { name: "model", label: "Model", type: "text" },
    { name: "unit", label: "Unit", type: "text", placeholder: "pcs, kW, m" },
    {
      name: "pricing_method",
      label: "Pricing method",
      type: "select",
      options: [
        { value: "fixed_quantity", label: "Fixed quantity" },
        { value: "per_watt", label: "Per watt (BDT/Wp)" },
        { value: "per_meter", label: "Per meter (BDT/m)" },
      ],
    },
    { name: "standard_cost", label: "Standard cost", type: "number", step: "0.01" },
    { name: "selling_price", label: "Selling price", type: "number", step: "0.01" },
    { name: "vat_rate", label: "VAT rate (%)", type: "number", step: "0.01" },
    { name: "wattage", label: "Wattage (W)", type: "number", step: "0.01" },
    { name: "capacity", label: "Capacity (kWh/kW)", type: "number", step: "0.01" },
    { name: "voltage", label: "Voltage (V)", type: "number", step: "0.01" },
    { name: "current_rating", label: "Current (A)", type: "number", step: "0.01" },
    { name: "warranty_months", label: "Warranty (months)", type: "number" },
    { name: "reorder_level", label: "Reorder level", type: "number", step: "0.01" },
    { name: "minimum_stock", label: "Minimum stock", type: "number", step: "0.01" },
    { name: "track_serial", label: "Track serial numbers", type: "checkbox" },
    { name: "track_batch", label: "Track batches", type: "checkbox" },
    { name: "is_active", label: "Active", type: "checkbox" },
    { name: "description", label: "Description", type: "textarea", colSpan: 2 },
  ];

  if (full) {
    fields.push(
      { name: "barcode", label: "Barcode", type: "text" },
      { name: "qr_code", label: "QR code", type: "text" },
      {
        name: "tax_category",
        label: "Tax category",
        type: "select",
        options: [
          { value: "standard", label: "Standard" },
          { value: "reduced", label: "Reduced" },
          { value: "zero", label: "Zero rated" },
          { value: "exempt", label: "Exempt" },
        ],
      },
      {
        name: "default_supplier_id",
        label: "Default supplier",
        type: "select",
        options: suppliers.map((s) => ({ value: String(s.id), label: s.name })),
      },
      {
        name: "inventory_account_id",
        label: "Inventory GL account",
        type: "select",
        options: inventoryAccounts.map((a) => ({
          value: String(a.id),
          label: `${a.code} — ${a.name}`,
        })),
      },
      {
        name: "specifications_text",
        label: "Extended specifications",
        type: "textarea",
        colSpan: 2,
        placeholder: "Cell Type: Mono PERC\nEfficiency: 21.3%",
      }
    );
  }

  return includeCostFields ? fields : fields.filter((field) => field.name !== "standard_cost");
}

export function productToFormValues(product: Product): Record<string, unknown> {
  return {
    name: product.name,
    sku: product.sku ?? "",
    category_id: product.category_id ? String(product.category_id) : "",
    brand: product.brand ?? "",
    model: product.model ?? "",
    unit: product.unit ?? "pcs",
    pricing_method: product.pricing_method ?? "fixed_quantity",
    standard_cost: product.standard_cost,
    selling_price: product.selling_price,
    vat_rate: product.vat_rate,
    wattage: product.wattage ?? "",
    capacity: product.capacity ?? "",
    voltage: product.voltage ?? "",
    current_rating: product.current_rating ?? "",
    warranty_months: product.warranty_months ?? "",
    reorder_level: product.reorder_level,
    minimum_stock: product.minimum_stock,
    track_serial: product.track_serial ?? false,
    track_batch: product.track_batch ?? false,
    is_active: product.is_active ?? true,
    description: product.description ?? "",
    barcode: product.barcode ?? "",
    qr_code: product.qr_code ?? "",
    tax_category: product.tax_category ?? "standard",
    default_supplier_id: product.default_supplier_id ? String(product.default_supplier_id) : "",
    inventory_account_id: product.inventory_account_id ? String(product.inventory_account_id) : "",
    specifications_text: specsToText(product.specifications),
  };
}

export function formValuesToProductPayload(values: Record<string, unknown>): Record<string, unknown> {
  const { specifications_text, ...rest } = values;
  const payload: Record<string, unknown> = {
    ...rest,
    category_id: rest.category_id ? Number(rest.category_id) : null,
    default_supplier_id: rest.default_supplier_id ? Number(rest.default_supplier_id) : null,
    inventory_account_id: rest.inventory_account_id ? Number(rest.inventory_account_id) : null,
  };

  if (typeof specifications_text === "string") {
    payload.specifications = textToSpecs(specifications_text);
  }

  return payload;
}
