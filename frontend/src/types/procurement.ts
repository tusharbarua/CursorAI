import type { Supplier } from "./crm";
import type { User } from "./api";

export type PurchaseOrderStatus =
  | "draft"
  | "pending_approval"
  | "approved"
  | "sent"
  | "partial_received"
  | "received"
  | "closed"
  | "cancelled";

export type SupplierQuotationStatus =
  | "draft"
  | "received"
  | "shortlisted"
  | "selected"
  | "rejected";

export type GrnStatus = "draft" | "posted" | "cancelled";

export type VendorBillStatus = "draft" | "posted" | "partial" | "paid" | "cancelled";

export type PaymentMethod =
  | "cash"
  | "bank_transfer"
  | "cheque"
  | "bkash"
  | "nagad"
  | "card";

export interface PurchaseOrderLine {
  id?: number;
  line_number?: number;
  description: string;
  product_id?: number | null;
  product?: { id: number; sku?: string | null; name: string; category?: { name: string } | null };
  warehouse_id?: number | null;
  quantity: number;
  received_quantity?: number;
  unit: string;
  unit_price: number;
  discount_amount?: number;
  vat_rate?: number;
  vat_amount?: number;
  line_total?: number;
  expected_delivery_date?: string | null;
  warranty_months?: number | null;
  warranty_terms?: string | null;
  procurement_category?: string | null;
}

export interface PurchaseOrderApproval {
  id: number;
  action: string;
  approval_level?: string | null;
  comments?: string | null;
  user?: User | null;
  created_at: string;
}

export interface PurchaseOrder {
  id: number;
  po_number: string;
  revision_number: number;
  status: PurchaseOrderStatus;
  supplier_id: number;
  supplier?: Supplier;
  project_id?: number | null;
  warehouse_id?: number | null;
  order_date: string;
  expected_delivery_date?: string | null;
  subtotal: number;
  discount_amount: number;
  vat_rate: number;
  vat_amount: number;
  vat_inclusive: boolean;
  total_amount: number;
  currency: string;
  terms?: string | null;
  payment_terms?: string | null;
  general_terms?: string | null;
  verification_code?: string | null;
  internal_notes?: string | null;
  delivery_address?: string | null;
  payment_terms_days?: number | null;
  warehouse?: { id: number; name: string; code?: string };
  lines?: PurchaseOrderLine[];
  approvals?: PurchaseOrderApproval[];
  goods_received_notes?: GoodsReceivedNote[];
  vendor_bills?: VendorBill[];
  created_at?: string;
}

export interface SupplierQuotationLine {
  id?: number;
  description: string;
  product_id?: number | null;
  quantity: number;
  unit: string;
  unit_price: number;
  vat_rate?: number;
  vat_amount?: number;
  line_total?: number;
}

export interface SupplierQuotation {
  id: number;
  quotation_number: string;
  supplier_id: number;
  supplier?: Supplier;
  quotation_date: string;
  valid_until?: string | null;
  delivery_days?: number | null;
  warranty_months?: number | null;
  payment_terms_days?: number | null;
  subtotal: number;
  vat_amount: number;
  total_amount: number;
  vat_inclusive: boolean;
  recommendation_score?: number | null;
  status: SupplierQuotationStatus;
  is_selected: boolean;
  notes?: string | null;
  lines?: SupplierQuotationLine[];
}

export interface SupplierQuotationComparison {
  quotation: SupplierQuotation;
  scores: {
    price: number;
    delivery: number;
    warranty: number;
    payment_terms: number;
    total: number;
  };
}

export interface GrnItem {
  id?: number;
  purchase_order_line_id?: number | null;
  product_id?: number | null;
  description: string;
  quantity_received: number;
  quantity_damaged?: number;
  unit: string;
  unit_cost?: number;
  batch_number?: string | null;
  serial_number?: string | null;
  warehouse_id?: number | null;
  inspection_notes?: string | null;
}

export interface GoodsReceivedNote {
  id: number;
  grn_number: string;
  purchase_order_id: number;
  purchase_order?: PurchaseOrder;
  supplier_id?: number | null;
  supplier?: Supplier;
  warehouse_id: number;
  received_date: string;
  status: GrnStatus;
  notes?: string | null;
  inspection_notes?: string | null;
  vendor_bill_id?: number | null;
  items?: GrnItem[];
}

export interface VendorBill {
  id: number;
  bill_number: string;
  supplier_invoice_no?: string | null;
  supplier_id: number;
  supplier?: Supplier;
  purchase_order_id?: number | null;
  goods_received_note_id?: number | null;
  bill_date: string;
  due_date?: string | null;
  status: VendorBillStatus;
  subtotal: number;
  vat_amount: number;
  total_amount: number;
  paid_amount: number;
  balance_amount: number;
  days_overdue?: number;
  payments?: VendorBillPayment[];
}

export interface VendorBillPayment {
  id: number;
  vendor_bill_id: number;
  payment_number: string;
  receipt_number?: string | null;
  payment_date: string;
  amount: number;
  is_advance: boolean;
  allocated_from_advance: boolean;
  payment_method: PaymentMethod;
  reference_no?: string | null;
}

export interface ProcurementDashboardStats {
  pending_approval_count: number;
  overdue_delivery_count: number;
  due_soon_count: number;
  open_po_value: number;
}

export interface RecordVendorPaymentPayload {
  amount: number;
  payment_date?: string;
  payment_method: PaymentMethod;
  reference_no?: string;
  bank_account_id?: number;
  is_advance?: boolean;
  allocated_from_advance?: boolean;
  notes?: string;
}
