import type { Customer } from "./crm";

export type QuotationStatus =
  | "draft"
  | "sent"
  | "under_review"
  | "approved"
  | "rejected"
  | "expired"
  | "converted";

export interface SolarSummary {
  capacity_kw?: number;
  monthly_generation_kwh?: number;
  yearly_generation_kwh?: number;
  monthly_savings_bdt?: number;
  yearly_savings_bdt?: number;
  payback_years?: number;
  roi_percent?: number;
  equipment_brands?: string[];
  system_type?: string;
}

export interface QuotationLine {
  id?: number;
  line_number?: number;
  sort_order?: number;
  group_id?: number | null;
  temp_group_id?: string;
  item_type?: string;
  product_id?: number | null;
  description: string;
  specifications?: Record<string, string | number>;
  quantity: number;
  unit: string;
  unit_price: number;
  discount_amount?: number;
  vat_rate?: number;
  vat_amount?: number;
  line_total?: number;
  is_optional?: boolean;
}

export interface QuotationItemGroup {
  id?: number;
  temp_id?: string;
  name: string;
  sort_order?: number;
}

export interface QuotationApproval {
  id: number;
  action: string;
  approval_level: string;
  comments?: string;
  user?: { id: number; name: string };
  created_at: string;
}

export interface Quotation {
  id: number;
  quotation_number: string;
  revision_number: number;
  title?: string;
  status: QuotationStatus;
  customer_id: number;
  customer?: Customer;
  lead_id?: number;
  project_id?: number;
  quotation_template_id?: number;
  quotation_terms_id?: number;
  contact_person?: string;
  project_location?: string;
  quotation_date: string;
  valid_until?: string;
  subtotal: number;
  discount_amount: number;
  vat_rate: number;
  vat_amount: number;
  vat_type: string;
  vat_inclusive: boolean;
  total_amount: number;
  currency: string;
  capacity_kw?: number;
  solar_summary?: SolarSummary;
  custom_terms_html?: string;
  internal_notes?: string;
  customer_notes?: string;
  verification_code?: string;
  converted_invoice_id?: number;
  converted_project_id?: number;
  sent_at?: string;
  approved_at?: string;
  lines?: QuotationLine[];
  item_groups?: QuotationItemGroup[];
  approvals?: QuotationApproval[];
  created_at?: string;
}

export interface QuotationTemplate {
  id: number;
  name: string;
  is_default: boolean;
  logo_path?: string;
  header_title: string;
  header_text?: string;
  office_address?: string;
  phone_numbers?: string[];
  email?: string;
  website?: string;
  social_links?: Record<string, string>;
  footer_thank_you?: string;
  bank_details?: Record<string, string>;
  payment_instructions?: string;
  signature_block?: string;
  warranty_notes?: string;
  disclaimer?: string;
  is_active: boolean;
}

export interface QuotationTermClause {
  id?: number;
  title: string;
  content: string;
  sort_order: number;
  is_enabled: boolean;
}

export interface QuotationTerms {
  id: number;
  name: string;
  category: string;
  is_default: boolean;
  intro?: string;
  is_active: boolean;
  clauses?: QuotationTermClause[];
}

export interface QuotationFormPayload {
  customer_id: number;
  title?: string;
  contact_person?: string;
  project_location?: string;
  quotation_date: string;
  valid_until?: string;
  discount_amount?: number;
  vat_rate?: number;
  vat_inclusive?: boolean;
  capacity_kw?: number;
  quotation_template_id?: number;
  quotation_terms_id?: number;
  custom_terms_html?: string;
  internal_notes?: string;
  customer_notes?: string;
  solar_summary?: SolarSummary;
  groups?: QuotationItemGroup[];
  lines: QuotationLine[];
}
