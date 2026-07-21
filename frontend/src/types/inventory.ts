import type { Supplier } from "./crm";

export type WarehouseType = "main" | "site" | "transit" | "damaged" | "project";
export type StockAction = "stock_in" | "stock_out" | "adjust" | "opening" | "damage";
export type SolarCategory =
  | "panel"
  | "inverter"
  | "battery"
  | "structure"
  | "cable"
  | "connector"
  | "meter"
  | "accessory"
  | "service"
  | "other";

export interface ProductCategory {
  id: number;
  parent_id?: number | null;
  code: string;
  slug?: string | null;
  name: string;
  solar_category?: SolarCategory | null;
  is_active?: boolean;
  is_system?: boolean;
  sort_order?: number;
}

export interface Warehouse {
  id: number;
  code: string;
  name: string;
  type?: WarehouseType | null;
  address?: string | null;
  district?: string | null;
  manager_id?: number | null;
  is_active?: boolean;
  is_default?: boolean;
  created_at?: string;
}

export interface Product {
  id: number;
  category_id?: number | null;
  category?: ProductCategory | null;
  sku?: string | null;
  name: string;
  description?: string | null;
  brand?: string | null;
  model?: string | null;
  unit?: string | null;
  pricing_method?: "fixed_quantity" | "per_watt" | "per_meter" | null;
  standard_cost?: number;
  selling_price: number;
  vat_rate: number;
  track_serial?: boolean;
  track_batch?: boolean;
  reorder_level: number;
  minimum_stock: number;
  wattage?: number | null;
  capacity?: number | null;
  voltage?: number | null;
  current_rating?: number | null;
  warranty_months?: number | null;
  barcode?: string | null;
  qr_code?: string | null;
  tax_category?: string | null;
  default_supplier_id?: number | null;
  default_supplier?: Supplier | null;
  inventory_account_id?: number | null;
  is_active?: boolean;
  specifications?: Record<string, unknown> | null;
  image_path?: string | null;
  deleted_at?: string | null;
  created_at?: string;
}

export interface StockMovement {
  id: number;
  movement_number: string;
  warehouse_id: number;
  warehouse?: Warehouse | null;
  product_id: number;
  product?: Product | null;
  movement_type: string;
  quantity: number;
  unit_cost: number;
  total_cost: number;
  reference_type?: string | null;
  reference_id?: number | null;
  batch_number?: string | null;
  serial_number?: string | null;
  notes?: string | null;
  journal_entry_id?: number | null;
  movement_at?: string | null;
  created_at?: string;
}

export interface StockMovementPayload {
  action: StockAction;
  warehouse_id: number;
  product_id: number;
  quantity: number;
  unit_cost?: number;
  notes?: string;
  for_sale?: boolean;
  batch_number?: string;
  serial_number?: string;
  supplier_id?: number;
}

export interface LowStockItem {
  warehouse_id: number;
  warehouse_name: string;
  product_id: number;
  sku?: string | null;
  product_name: string;
  quantity_on_hand: number;
  quantity_available: number;
  reorder_level: number;
  minimum_stock: number;
}

export interface WarehouseSummaryItem {
  warehouse_id: number;
  warehouse_code: string;
  warehouse_name: string;
  product_count: number;
  total_quantity: number;
  total_value?: number;
}

export interface WarehouseSummaryReport {
  warehouses: WarehouseSummaryItem[];
  grand_total_value?: number | null;
}

export type CreateProductPayload = Pick<Product, "name"> &
  Partial<Omit<Product, "id" | "created_at" | "category" | "default_supplier">>;

export type CreateWarehousePayload = Pick<Warehouse, "name"> &
  Partial<Omit<Warehouse, "id" | "created_at">>;
