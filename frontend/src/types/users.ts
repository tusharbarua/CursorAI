export interface TeamRole {
  id: number;
  name: string;
  description?: string;
  has_financial_access?: boolean;
}

export interface CreateUserPayload {
  name: string;
  email: string;
  password: string;
  phone?: string;
  designation?: string;
  department?: string;
  roles: string[];
  is_active?: boolean;
  has_financial_access?: boolean;
}

export interface UpdateUserPayload {
  name?: string;
  phone?: string;
  designation?: string;
  department?: string;
  roles?: string[];
  is_active?: boolean;
  has_financial_access?: boolean;
}

export interface ResetUserPasswordPayload {
  password: string;
  password_confirmation: string;
}

export const TEAM_ROLE_OPTIONS = [
  { value: "super-admin", label: "Super Admin" },
  { value: "director", label: "Director" },
  { value: "accounts", label: "Accounts" },
  { value: "sales", label: "Sales" },
  { value: "procurement", label: "Procurement" },
  { value: "engineer", label: "Engineer" },
  { value: "store-manager", label: "Store Manager" },
  { value: "hr", label: "HR" },
  { value: "viewer", label: "Viewer" },
] as const;

export const DEPARTMENT_OPTIONS = [
  "Executive",
  "Sales",
  "Accounts",
  "Procurement",
  "Inventory",
  "Projects",
  "Engineering",
  "HR",
  "Operations",
] as const;
