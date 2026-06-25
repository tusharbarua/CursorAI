import type { User } from "./api";

export type CustomerStatus = "active" | "inactive" | "prospect" | "blocked";
export type CustomerType = "residential" | "commercial" | "industrial" | "government";
export type SupplierStatus = "active" | "inactive" | "blocked";

export interface Customer {
  id: number;
  code: string;
  name: string;
  contact_person?: string | null;
  customer_type?: CustomerType | null;
  email?: string | null;
  phone?: string | null;
  alternate_phone?: string | null;
  tin_number?: string | null;
  bin_number?: string | null;
  nid_number?: string | null;
  trade_license?: string | null;
  billing_address?: string | null;
  shipping_address?: string | null;
  site_address?: string | null;
  district?: string | null;
  upazila?: string | null;
  lead_source?: string | null;
  assigned_sales_engineer_id?: number | null;
  assigned_sales_engineer?: User | null;
  credit_limit: number;
  opening_balance: number;
  payment_terms_days?: number | null;
  account_receivable_id?: number | null;
  is_vat_registered?: boolean;
  is_active?: boolean;
  status: CustomerStatus;
  metadata?: Record<string, unknown> | null;
  notes?: string | null;
  projects?: CustomerProject[];
  quotations_count?: number;
  deleted_at?: string | null;
  created_at?: string;
  updated_at?: string;
}

export interface CustomerProject {
  id: number;
  name: string;
  code?: string;
  status?: string;
  stage?: string;
  capacity_kw?: number;
}

export interface Supplier {
  id: number;
  code: string;
  name: string;
  contact_person?: string | null;
  email?: string | null;
  phone?: string | null;
  tin_number?: string | null;
  bin_number?: string | null;
  address?: string | null;
  product_categories?: string[] | null;
  payment_terms?: string | null;
  payment_terms_days?: number | null;
  bank_details?: Record<string, string> | null;
  opening_balance: number;
  account_payable_id?: number | null;
  is_vat_registered?: boolean;
  is_active?: boolean;
  status: SupplierStatus;
  notes?: string | null;
  created_at?: string;
  updated_at?: string;
}

export interface LedgerEntry {
  id?: number | string;
  date: string;
  type?: string;
  entry_type?: string;
  source_type?: string;
  source_id?: number | null;
  reference: string;
  reference_id?: number | string;
  debit: number;
  credit: number;
  description: string;
  notes?: string | null;
  balance?: number;
  is_editable?: boolean;
  created_by?: string | null;
  updated_by?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

export interface SupplierLedgerSummary {
  amount_we_owe: number;
  advance_balance: number;
  net_balance: number;
}

export interface LedgerReport {
  customer_id?: number;
  supplier_id?: number;
  customer_code?: string;
  supplier_code?: string;
  customer_name?: string;
  supplier_name?: string;
  opening_balance: number;
  opening_net_balance?: number;
  closing_balance: number;
  summary?: SupplierLedgerSummary;
  movements: LedgerEntry[];
}

export type SupplierLedgerEntryType = "payment_made" | "supplier_due" | "advance_paid" | "po_approved";

export interface SupplierLedgerEntryRecord {
  id: number;
  supplier_id: number;
  transaction_date: string;
  entry_type: SupplierLedgerEntryType;
  source_type: string;
  source_id?: number | null;
  reference?: string | null;
  description?: string | null;
  notes?: string | null;
  debit: number;
  credit: number;
  amount: number;
  is_editable: boolean;
  created_by?: { id: number; name: string } | null;
  updated_by?: { id: number; name: string } | null;
  created_at?: string;
  updated_at?: string;
}

export interface StoreSupplierLedgerEntryPayload {
  transaction_date: string;
  entry_type: SupplierLedgerEntryType;
  amount: number;
  reference?: string;
  description?: string;
  notes?: string;
}

export interface AgingBuckets {
  current: number;
  "1_30": number;
  "31_60": number;
  "61_90": number;
  "90_plus": number;
}

export interface AgingInvoice {
  invoice_id: number;
  invoice_number: string;
  invoice_date: string;
  due_date?: string | null;
  balance_amount: number;
  days_overdue: number;
  bucket: string;
}

export interface AgingReport {
  customer_id?: number;
  supplier_id?: number;
  customer_code?: string;
  supplier_code?: string;
  customer_name?: string;
  supplier_name?: string;
  total_outstanding: number;
  buckets: AgingBuckets;
  invoices: AgingInvoice[];
}

export interface InvoicePayment {
  payment_number: string;
  payment_date: string;
  amount: number;
  payment_method?: string;
}

export interface CustomerTransaction {
  id: number;
  invoice_number: string;
  invoice_date: string;
  due_date?: string | null;
  status: string;
  total_amount: number;
  paid_amount: number;
  balance_amount: number;
  payments: InvoicePayment[];
}

export type CreateCustomerPayload = Pick<Customer, "name"> &
  Partial<
    Omit<Customer, "id" | "code" | "created_at" | "updated_at" | "assigned_sales_engineer" | "projects" | "quotations_count" | "deleted_at">
  >;

export type UpdateCustomerPayload = CreateCustomerPayload;

export type CreateSupplierPayload = Pick<Supplier, "name"> &
  Partial<Omit<Supplier, "id" | "code" | "created_at" | "updated_at">>;
