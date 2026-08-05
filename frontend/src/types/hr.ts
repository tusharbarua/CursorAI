export type EmploymentType =
  | "permanent"
  | "probation"
  | "contractual"
  | "part_time"
  | "intern"
  | "contract";

export type EmploymentStatus =
  | "active"
  | "on_leave"
  | "suspended"
  | "resigned"
  | "terminated";

export interface Department {
  id: number;
  code: string;
  name: string;
  description?: string | null;
  is_active: boolean;
}

export interface Designation {
  id: number;
  name: string;
  department_id?: number | null;
  department?: Department | null;
  description?: string | null;
  is_active: boolean;
}

export interface Shift {
  id: number;
  name: string;
  start_time: string;
  end_time: string;
  grace_period_minutes: number;
  half_day_threshold_hours?: number | null;
  working_hours: number;
  weekly_off_days?: number[] | null;
  is_default: boolean;
  is_active: boolean;
}

export interface EmployeeSalary {
  basic_salary?: number;
  house_rent?: number;
  medical_allowance?: number;
  transport_allowance?: number;
  mobile_allowance?: number;
  other_allowance?: number;
  gross_salary?: number;
  provident_fund?: number;
  tax_deduction?: number;
  other_deduction?: number;
  net_salary?: number;
}

export interface Employee {
  id: number;
  employee_code: string;
  first_name: string;
  last_name?: string | null;
  full_name?: string;
  photo_path?: string | null;
  photo_url?: string | null;
  email?: string | null;
  phone?: string | null;
  department_id?: number | null;
  designation_id?: number | null;
  designation?: Designation | null;
  department?: Department | null;
  user_id?: number | null;
  reporting_manager_id?: number | null;
  join_date?: string | null;
  employment_type?: EmploymentType;
  employment_status?: EmploymentStatus;
  work_location?: string | null;
  branch_office?: string | null;
  is_active: boolean;
  salary?: EmployeeSalary | null;
  can_view_sensitive?: boolean;
  photo_mime_type?: string | null;
  photo_size?: number | null;
}

export interface EmployeeDocument {
  id: number;
  employee_id: number;
  document_type: string;
  title?: string | null;
  original_file_name?: string | null;
  stored_file_name?: string | null;
  mime_type?: string | null;
  file_size?: number | null;
  version: number;
  notes?: string | null;
  uploaded_at?: string | null;
  archived_at?: string | null;
}

export interface HrDashboardStats {
  total_employees: number;
  active_employees: number;
  on_leave_today: number;
  present_today: number;
  late_today: number;
  absent_today: number;
  pending_leave_requests: number;
  current_month_payroll_cost: number;
  upcoming_contract_expiry: number;
  recent_joinings: Array<{ id: number; name: string; join_date: string }>;
  recent_activities: Array<{ description: string; created_at: string }>;
}

export interface LeaveType {
  id: number;
  name: string;
  code: string;
  annual_allocation: number;
  carry_forward_allowed: boolean;
  is_paid: boolean;
  is_active: boolean;
}

export interface LeaveRequest {
  id: number;
  employee_id: number;
  leave_type_id: number;
  employee?: Employee;
  leave_type?: LeaveType;
  start_date: string;
  end_date: string;
  total_days: number;
  reason?: string | null;
  status: "pending" | "approved" | "rejected" | "cancelled";
  approved_at?: string | null;
}

export interface AttendanceRecord {
  id: number;
  employee_id: number;
  employee?: Employee;
  attendance_date: string;
  check_in?: string | null;
  check_out?: string | null;
  status: string;
  work_hours?: number | null;
  remarks?: string | null;
}

export interface PayrollPeriod {
  id: number;
  period_number: string;
  month: number;
  year: number;
  start_date: string;
  end_date: string;
  status: "draft" | "processing" | "approved" | "paid" | "locked";
  total_gross: number;
  total_deductions: number;
  total_net: number;
}

export interface Payslip {
  id: number;
  employee_id: number;
  payroll_period_id: number;
  employee?: Employee;
  month: number;
  year: number;
  gross_salary: number;
  total_deduction: number;
  net_payable: number;
  payment_status: string;
}

export interface LeaveBalance {
  id: number;
  employee_id: number;
  leave_type_id: number;
  employee?: Employee;
  leave_type?: LeaveType;
  year: number;
  allocated: number;
  used: number;
  carried_forward: number;
  balance: number;
}

export interface AppraisalCycle {
  id: number;
  name: string;
  year: number;
  start_date: string;
  end_date: string;
  status: "draft" | "active" | "closed";
  created_at?: string;
  updated_at?: string;
}

export type EmployeeAccountMode = "none" | "create_login" | "link_existing";

export interface CreateEmployeePayload {
  employee_code?: string;
  account_mode?: EmployeeAccountMode;
  user_id?: number | null;
  roles?: string[];
  password?: string;
  password_confirmation?: string;
  department_id?: number | null;
  designation_id?: number | null;
  reporting_manager_id?: number | null;
  first_name: string;
  last_name?: string | null;
  email?: string | null;
  phone?: string | null;
  date_of_birth?: string | null;
  gender?: string | null;
  present_address?: string | null;
  permanent_address?: string | null;
  emergency_contact_name?: string | null;
  emergency_contact_phone?: string | null;
  nid_number?: string | null;
  join_date?: string | null;
  employment_type?: EmploymentType;
  employment_status?: EmploymentStatus;
  work_location?: string | null;
  branch_office?: string | null;
  basic_salary?: number;
  house_rent?: number;
  medical_allowance?: number;
  transport_allowance?: number;
  mobile_allowance?: number;
  other_allowance?: number;
  gross_salary?: number;
  provident_fund?: number;
  tax_deduction?: number;
  other_deduction?: number;
  net_salary?: number;
  is_active?: boolean;
  onboard?: boolean;
  photo?: File;
}
