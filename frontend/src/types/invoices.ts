import type { Customer } from "./crm";

export type InvoiceStatus =
  | "draft"
  | "unpaid"
  | "partial"
  | "paid"
  | "overdue"
  | "cancelled"
  | "refunded"
  | "posted";

export type InvoiceType =
  | "standard"
  | "progress"
  | "advance"
  | "final"
  | "credit_note"
  | "debit_note";

export type InvoiceBillingType = "full" | "partial" | "final" | "detailed" | "adhoc";

export type VatPricingMode = "exclusive" | "inclusive" | "zero";

export type PaymentMethod =
  | "cash"
  | "bank_transfer"
  | "cheque"
  | "bkash"
  | "nagad"
  | "card";

export interface InvoiceLine {
  id?: number;
  line_number?: number;
  sort_order?: number | null;
  description: string;
  product_id?: number | null;
  quantity: number;
  unit: string;
  unit_price: number;
  discount_amount?: number;
  vat_rate?: number;
  vat_amount?: number;
  line_total?: number;
  billing_category?: string | null;
  manual_amount_override?: boolean;
  calculated_line_total?: number | null;
  override_line_total?: number | null;
  override_reason?: string | null;
}

export interface InvoicePayment {
  id: number;
  invoice_id: number;
  payment_number: string;
  receipt_number?: string | null;
  payment_date: string;
  amount: number;
  is_advance: boolean;
  allocated_from_advance: boolean;
  payment_method: PaymentMethod;
  reference_no?: string | null;
  notes?: string | null;
  created_at?: string;
}

export interface Invoice {
  id: number;
  invoice_number: string;
  revision_number: number;
  invoice_type: InvoiceType;
  invoice_billing_type?: InvoiceBillingType | null;
  billing_milestone?: string | null;
  work_order_reference?: string | null;
  work_order_date?: string | null;
  mushak_challan_no?: string | null;
  status: InvoiceStatus;
  document_status?: string | null;
  payment_status?: string | null;
  customer_id: number;
  customer?: Customer;
  quotation_id?: number | null;
  approved_quotation_reference?: string | null;
  approved_quotation_date?: string | null;
  approved_contract_value?: number | null;
  previously_invoiced_at_creation?: number | null;
  remaining_billable_at_creation?: number | null;
  parent_invoice_id?: number | null;
  project_id?: number | null;
  invoice_date: string;
  due_date?: string | null;
  payment_type?: string | null;
  subtotal: number;
  discount_amount: number;
  vat_rate: number;
  vat_amount: number;
  ait_amount?: number;
  vat_type?: string;
  vat_inclusive: boolean;
  vat_pricing_mode?: VatPricingMode | null;
  is_zero_vat?: boolean;
  total_amount: number;
  paid_amount: number;
  balance_amount: number;
  currency: string;
  verification_code?: string | null;
  notes?: string | null;
  days_overdue?: number;
  posted_at?: string | null;
  sent_at?: string | null;
  lines?: InvoiceLine[];
  payments?: InvoicePayment[];
  created_at?: string;
  updated_at?: string;
}

export interface BillableQuotationOption {
  quotation_id: number;
  quotation_number: string;
  title?: string | null;
  project_id?: number | null;
  project_name?: string | null;
  status: string;
  outcome_status?: string | null;
  approved_at?: string | null;
  quotation_date?: string | null;
  capacity_kw?: number | null;
  vat_enabled: boolean;
  vat_inclusive: boolean;
  vat_rate: number;
  vat_type?: string | null;
  contract_value: number;
  posted_invoiced: number;
  draft_invoiced: number;
  credit_notes: number;
  remaining_billable: number;
  label: string;
}

export interface CustomerBillingOverview {
  commercial: {
    approved_quotation_value: number;
    sold_contract_value: number;
    previously_invoiced: number;
    current_draft_invoices: number;
    unbilled_contract_value: number;
  };
  accounting: {
    posted_invoice_value: number;
    accounts_receivable: number;
    amount_received: number;
    customer_advance: number;
    credit_notes: number;
    balance_due?: number;
    overdue_amount: number;
    refunds?: number | null;
  };
}

export interface InvoiceAgingSummary {
  total_outstanding: number;
  invoice_count: number;
  due_count: number;
  overdue_amount: number;
  buckets: {
    current: number;
    "1_30": number;
    "31_60": number;
    "61_90": number;
    "90_plus": number;
  };
}

export interface DeliveryChallanLine {
  id?: number;
  description: string;
  product_id?: number | null;
  quantity: number;
  unit: string;
  serial_number?: string | null;
}

export type DeliveryChallanStatus = "draft" | "dispatched" | "delivered" | "cancelled";

export interface DeliveryChallan {
  id: number;
  challan_number: string;
  customer_id: number;
  customer?: Customer;
  invoice_id?: number | null;
  quotation_id?: number | null;
  project_id?: number | null;
  challan_date: string;
  status: DeliveryChallanStatus;
  vehicle_no?: string | null;
  driver_name?: string | null;
  received_by_name?: string | null;
  delivery_address?: string | null;
  delivered_at?: string | null;
  signature_notes?: string | null;
  lines?: DeliveryChallanLine[];
  created_at?: string;
}

export interface RecordPaymentPayload {
  amount: number;
  payment_date?: string;
  payment_method: PaymentMethod;
  reference_no?: string;
  bank_account_id?: number;
  is_advance?: boolean;
  allocated_from_advance?: boolean;
  notes?: string;
}
