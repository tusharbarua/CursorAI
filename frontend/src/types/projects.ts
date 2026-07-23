import type { Customer } from "./crm";
import type { User } from "./api";

export type ProjectStatus = "planning" | "active" | "on_hold" | "completed" | "cancelled";

export type ProjectStageStatus =
  | "pending"
  | "in_progress"
  | "submitted_for_approval"
  | "approved"
  | "rejected"
  | "blocked"
  | "completed"
  | "skipped";

export type TaskStatus = "pending" | "in_progress" | "on_hold" | "completed" | "cancelled" | "done" | "blocked";

export interface ProjectStageAssignment {
  id: number;
  user_id: number;
  user?: User | null;
}

export interface ProjectStage {
  id: number;
  stage_code: string;
  stage_name: string;
  stage_number: number;
  status: ProjectStageStatus;
  sla_days?: number | null;
  target_date?: string | null;
  started_at?: string | null;
  completed_at?: string | null;
  submitted_at?: string | null;
  approved_at?: string | null;
  notes?: string | null;
  completion_notes?: string | null;
  rejection_reason?: string | null;
  assignments?: ProjectStageAssignment[];
  tasks?: ProjectTask[];
}

export interface ProjectTask {
  id: number;
  project_id: number;
  title: string;
  description?: string | null;
  status: TaskStatus;
  priority: string;
  progress_percent: number;
  assigned_to?: number | null;
  assignee?: User | null;
  due_date?: string | null;
  checklist?: unknown[] | null;
}

export interface ProjectBomItem {
  id: number;
  product_id?: number | null;
  description: string;
  unit: string;
  required_quantity: number;
  reserved_quantity: number;
  delivered_quantity: number;
  installed_quantity: number;
  unit_cost: number;
  procurement_category?: string | null;
  remarks?: string | null;
}

export interface ProjectBom {
  id: number;
  project_id: number;
  version: string;
  status: string;
  estimated_cost: number;
  actual_cost: number;
  line_items?: ProjectBomItem[];
}

export interface ProjectMaterialDispatch {
  id: number;
  dispatch_number: string;
  dispatch_date: string;
  status: string;
  received_at?: string | null;
}

export interface NetMeteringTracker {
  id: number;
  project_id: number;
  utility_provider?: string | null;
  application_status: string;
  application_submitted_at?: string | null;
  survey_date?: string | null;
  approval_date?: string | null;
  inspection_date?: string | null;
  meter_installation_date?: string | null;
  synchronization_date?: string | null;
  final_approval_date?: string | null;
  next_reminder_date?: string | null;
  documents_submitted?: Record<string, boolean> | null;
  notes?: string | null;
}

export interface ProjectSiteReport {
  id: number;
  report_type: string;
  report_date: string;
  progress_percent?: number | null;
  notes?: string | null;
  engineer?: User | null;
}

export interface ProjectStageLog {
  id: number;
  from_stage?: string | null;
  to_stage: string;
  comments?: string | null;
  user?: User | null;
  created_at: string;
}

export interface Project {
  id: number;
  project_code: string;
  name: string;
  customer_id: number;
  customer?: Customer;
  quotation_id?: number | null;
  project_type: string;
  status: ProjectStatus;
  current_stage: string;
  stage_number: number;
  stage_template?: "legacy" | "execution";
  capacity_kw?: number | null;
  contract_value: number;
  quotation_value?: number;
  projected_cost?: number;
  projected_profit?: number;
  projected_profit_margin_percent?: number;
  actual_bom_cost?: number;
  budget_amount?: number;
  payment_status?: string;
  installation_progress?: number;
  testing_progress?: number;
  procurement_status?: string;
  commissioning_status?: string;
  net_metering_status?: string;
  delivery_status?: string;
  site_address?: string | null;
  district?: string | null;
  target_completion_date?: string | null;
  technical_specs?: Record<string, unknown> | null;
  engineering_notes?: string | null;
  project_manager?: User | null;
  site_supervisor?: User | null;
  created_by?: number | null;
  creator?: {
    id: number | null;
    name: string;
    roles?: string[];
  } | null;
  stages?: ProjectStage[];
  tasks?: ProjectTask[];
  boms?: ProjectBom[];
  material_dispatches?: ProjectMaterialDispatch[];
  site_reports?: ProjectSiteReport[];
  net_metering_tracker?: NetMeteringTracker | null;
  stage_logs?: ProjectStageLog[];
  created_at?: string;
}

export interface ProjectFinancialSummary {
  contract_value: number;
  budget_amount: number;
  invoiced_total: number;
  draft_invoiced_total?: number;
  unbilled_contract_value?: number;
  paid_total: number;
  outstanding: number;
  actual_cost: number;
  profit: number;
  margin_percent: number;
  material_cost: number;
  labor_cost: number;
  misc_cost: number;
  purchase_orders_total: number;
  retention_amount: number;
  quotation_total?: number | null;
  commercial?: {
    approved_quotation_value: number;
    sold_contract_value: number;
    previously_invoiced: number;
    current_draft_invoices: number;
    unbilled_contract_value: number;
    completion_percent?: number;
  };
  accounting?: {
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

export interface ProjectProfitability {
  quotation_value: number;
  projected_cost: number;
  projected_profit: number;
  projected_profit_margin_percent: number;
  actual_bom_cost: number;
  actual_profit: number;
  actual_profit_margin_percent: number;
  cost_variance: number;
  cost_variance_percent: number;
  variance_status: "cost_overrun" | "cost_saving" | "neutral";
}

export interface ProjectDashboardSummary {
  overall_progress_percent: number;
  current_stage?: {
    code: string;
    name: string;
    status: string;
    target_date?: string | null;
  } | null;
  assigned_team: Array<{ user_id: number; name?: string; role?: string }>;
  pending_tasks_count: number;
  overdue_tasks_count: number;
  overdue_tasks: Array<{ id: number; title: string; due_date?: string; assignee?: string }>;
  bom_status?: string | null;
  procurement_status?: string | null;
  financial_summary: ProjectFinancialSummary;
  profitability: ProjectProfitability;
}

export interface ProjectDashboard {
  summary: {
    total_projects: number;
    active_projects: number;
    overdue_projects: number;
    total_contract_value: number;
    net_metering_reminders_due: number;
  };
  by_stage: Record<string, number>;
  by_status: Record<string, number>;
  team_workload: Array<{ user?: User; open_tasks: number }>;
  recent_activity: ProjectStageLog[];
}

export type KanbanBoard = Record<TaskStatus, ProjectTask[]>;
