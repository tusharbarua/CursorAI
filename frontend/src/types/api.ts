export interface ApiResponse<T> {
  data: T;
  message?: string;
}

export interface PaginatedResponse<T> {
  data: T[];
  meta: PaginationMeta;
  links?: PaginationLinks;
}

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from?: number;
  to?: number;
}

export interface PaginationLinks {
  first: string | null;
  last: string | null;
  prev: string | null;
  next: string | null;
}

export interface LinkedEmployeeSummary {
  id: number;
  employee_code: string;
  full_name?: string;
  is_active?: boolean;
}

export interface User {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  designation?: string | null;
  department?: string | null;
  employee_code?: string | null;
  is_active?: boolean;
  is_system_account?: boolean;
  must_change_password?: boolean;
  password_set_at?: string | null;
  system_account_reason?: string | null;
  linked_employee?: LinkedEmployeeSummary | null;
  avatar_url?: string | null;
  role?: Role;
  roles?: string[];
  permissions?: string[];
  has_financial_access?: boolean;
  can_view_product_cost?: boolean;
  can_view_quotation_costing?: boolean;
  can_manage_products?: boolean;
  organization_id?: number;
  organization?: Organization;
  last_login_at?: string | null;
  created_at?: string;
}

export interface Organization {
  id: number;
  name: string;
  legal_name?: string;
  tin_number?: string;
  bin_number?: string;
  email?: string;
  phone?: string;
  address?: string;
  city?: string;
  district?: string;
  currency: string;
  default_vat_rate: number;
  timezone: string;
}

export interface ChartOfAccount {
  id: number;
  parent_id: number | null;
  code: string;
  name: string;
  root_type: string;
  account_type: string;
  is_group: boolean;
  is_system: boolean;
  is_active: boolean;
  opening_balance: number;
  current_balance: number;
  children?: ChartOfAccount[];
}

export interface JournalEntryLine {
  id?: number;
  account_id: number;
  debit: number;
  credit: number;
  description?: string;
  account?: ChartOfAccount;
}

export interface JournalEntry {
  id: number;
  entry_number: string;
  entry_date: string;
  entry_type: string;
  status: "draft" | "posted" | "reversed";
  narration?: string;
  total_debit: number;
  total_credit: number;
  lines?: JournalEntryLine[];
}

export interface Role {
  id: number;
  name: string;
  slug: string;
}

export interface AuthLoginRequest {
  email: string;
  password: string;
  remember?: boolean;
}

export interface AuthLoginResponse {
  token: string;
  token_type: string;
  user: User;
}

export interface ApiSuccessResponse<T> {
  success: boolean;
  message: string;
  data: T;
}

export interface ApiError {
  message: string;
  errors?: Record<string, string[]>;
}

export interface DashboardOverview {
  kpis: Record<string, { value: number; currency?: string; count?: number; change_percent?: number }>;
  charts: {
    monthly_revenue: Array<{ month: string; revenue: number; target: number }>;
    cash_flow: Array<{ label: string; value: number }>;
    project_progress: Array<{
      id: number;
      name: string;
      code: string;
      progress: number;
      stage: string;
      status: string;
      capacity_kw?: number;
    }>;
  };
  alerts: Array<{ type: string; severity: string; message: string }>;
  recent_activity: Array<{ description: string; subject_type: string; created_at: string }>;
}

export interface DashboardKpi {
  label: string;
  value: string | number;
  change?: number;
  changeLabel?: string;
  trend?: "up" | "down" | "neutral";
}

export interface ChartDataPoint {
  name: string;
  value: number;
  [key: string]: string | number;
}

export type ModuleSlug =
  | "dashboard"
  | "accounting"
  | "sales"
  | "inventory"
  | "procurement"
  | "projects"
  | "documents"
  | "solar-tools"
  | "hr"
  | "reports"
  | "settings";
