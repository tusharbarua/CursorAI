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
  deposit_account_id?: number | null;
  reference_no?: string | null;
  notes?: string | null;
  reversed_at?: string | null;
  reversed_by?: number | null;
  reversal_reason?: string | null;
  reversal_journal_entry_id?: number | null;
  is_reversed?: boolean;
  created_at?: string;
}

export interface Invoice {
  id: number;
  invoice_number: string;
  revision_number: number;
  invoice_type: InvoiceType;
  billing_milestone?: string | null;
  mushak_challan_no?: string | null;
  status: InvoiceStatus;
  customer_id: number;
  customer?: Customer;
  quotation_id?: number | null;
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
  deposit_account_id?: number;
  bank_account_id?: number;
  is_advance?: boolean;
  allocated_from_advance?: boolean;
  notes?: string;
  reversal_reason?: string;
}
