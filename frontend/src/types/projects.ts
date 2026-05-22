import type { Customer } from "./crm";
import type { User } from "./api";

export type ProjectStatus = "planning" | "active" | "on_hold" | "completed" | "cancelled";

export type ProjectStageStatus = "pending" | "in_progress" | "completed" | "skipped";

export type TaskStatus = "todo" | "in_progress" | "review" | "done" | "blocked";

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
  notes?: string | null;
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
  description: string;
  unit: string;
  required_quantity: number;
  reserved_quantity: number;
  delivered_quantity: number;
  installed_quantity: number;
  unit_cost: number;
  procurement_category?: string | null;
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
  capacity_kw?: number | null;
  contract_value: number;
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
