import type { Customer } from "./crm";

export type QuotationStatus =
  | "draft"
  | "sent"
  | "under_review"
  | "approved"
  | "rejected"
  | "expired"
  | "converted";

export type QuotationOutcomeStatus = "pending_decision" | "unsold" | "sold" | "archived";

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
  specifications?: Record<string, unknown>;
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
  customer_id?: number | null;
  customer?: Customer;
  guest_name?: string | null;
  guest_email?: string | null;
  guest_phone?: string | null;
  guest_address?: string | null;
  is_guest_customer?: boolean;
  display_customer_name?: string;
  display_customer_email?: string | null;
  display_customer_phone?: string | null;
  display_customer_address?: string | null;
  customer_is_deleted?: boolean;
  lead_id?: number;
  project_id?: number;
  quotation_template_id?: number;
  quotation_terms_id?: number;
  contact_person?: string;
  project_location?: string;
  quotation_date: string;
  valid_until?: string;
  validity_days?: number;
  subtotal: number;
  discount_amount: number;
  vat_rate: number;
  vat_amount: number;
  vat_type: string;
  vat_inclusive: boolean;
  vat_enabled?: boolean;
  total_amount: number;
  currency: string;
  capacity_kw?: number;
  solar_summary?: SolarSummary;
  custom_terms_html?: string;
  internal_notes?: string;
  customer_notes?: string;
  verification_code?: string;
  verification_token?: string | null;
  issued_pdf_path?: string | null;
  issued_pdf_hash?: string | null;
  issued_pdf_at?: string | null;
  content_checksum?: string | null;
  converted_invoice_id?: number;
  converted_project_id?: number;
  outcome_status?: QuotationOutcomeStatus | null;
  outcome_at?: string | null;
  archived_at?: string | null;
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
  logo_url?: string;
  cover_image_url?: string;
  watermark_url?: string;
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
  styling?: {
    primary_color?: string;
    secondary_color?: string;
    accent_color?: string;
    cover_image_path?: string;
    watermark_path?: string;
    signature_image_path?: string;
    welcome_message?: string;
    default_validity_days?: number;
    prepared_by_name?: string;
    prepared_by_email?: string;
    signature_name?: string;
    signature_title?: string;
    verification_url_base?: string;
    proposal_signature_image_path?: string;
    proposal_signature_company_name?: string;
    proposal_signature_name?: string;
    proposal_signature_designation?: string;
    proposal_signature_phone?: string;
    proposal_signature_email?: string;
    proposal_signature_website?: string;
    proposal_signature_department?: string;
  };
  signature_image_url?: string;
  proposal_signature_image_url?: string;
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
  include_in_pdf?: boolean;
  clauses?: QuotationTermClause[];
}

export interface QuotationFormPayload {
  customer_id?: number | null;
  guest_name?: string;
  guest_email?: string;
  guest_phone?: string;
  guest_address?: string;
  is_guest_customer?: boolean;
  save_to_crm?: boolean;
  title?: string;
  contact_person?: string;
  project_location?: string;
  quotation_date: string;
  valid_until?: string;
  validity_days?: number;
  discount_amount?: number;
  vat_rate?: number;
  vat_inclusive?: boolean;
  vat_enabled?: boolean;
  vat_type?: string;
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
