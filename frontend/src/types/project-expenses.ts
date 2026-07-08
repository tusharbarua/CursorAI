export type ExpenseType =
  | "material"
  | "transport"
  | "accessories"
  | "manpower"
  | "fooding"
  | "hotel"
  | "others";

export type ExpenseStatus = "draft" | "submitted" | "verified" | "rejected";

export type ReceivedMedium = "cash" | "bkash" | "bank" | "cheque" | "old_balance" | "other";

export interface ExpenseLineInput {
  person_name?: string;
  description: string;
  amount: number;
  receipt?: File | null;
}

export interface ExpenseAttachmentInfo {
  id: number;
  original_file_name: string;
  mime_type?: string | null;
  file_size?: number | null;
  has_receipt: boolean;
}

export interface ProjectExpenseDashboard {
  project: {
    id: number;
    name: string;
    project_code: string;
    customer_name?: string | null;
    location?: string | null;
    status: string;
  };
  days_worked: number;
  manpower_total_entries: number;
  manpower_unique_names: number;
  total_expense: number;
  total_verified_expense: number;
  total_received: number;
  outstanding_payment: number;
  overflow_payment: number;
  work_completion_status: number;
  last_updated_by?: string | null;
  last_updated_at?: string | null;
  today_expense: number;
  today_received: number;
  sticky_notes: ProjectExpenseNote[];
}

export interface DailyExpenseRow {
  day_counter: string;
  date: string;
  total_expense: number;
  total_received: number;
  progress_percent: number;
  notes?: string | null;
  progress_entry_id?: number | null;
}

export interface ExpenseDetailLine {
  sn: number;
  line_id?: number;
  expense_type: ExpenseType;
  title: string;
  description: string;
  amount: number;
  remarks?: string | null;
  added_by?: string | null;
  added_at?: string | null;
  attachment?: ExpenseAttachmentInfo | null;
}

export interface ReceivedDetailLine {
  sn: number;
  entry_id?: number;
  amount: number;
  medium: ReceivedMedium;
  reference_no?: string | null;
  remarks?: string | null;
  received_by?: string | null;
  received_at?: string | null;
  attachment?: ExpenseAttachmentInfo | null;
}

export interface ProjectExpenseNote {
  id: number;
  note: string;
  created_by?: number;
  updated_by?: number;
  creator?: { id: number; name: string } | null;
  updater?: { id: number; name: string } | null;
  created_at?: string;
  updated_at?: string;
}

export const EXPENSE_TYPE_OPTIONS: { value: ExpenseType; label: string }[] = [
  { value: "material", label: "Material" },
  { value: "transport", label: "Transport" },
  { value: "accessories", label: "Accessories" },
  { value: "manpower", label: "Manpower" },
  { value: "fooding", label: "Fooding" },
  { value: "hotel", label: "Hotel" },
  { value: "others", label: "Others" },
];

export const RECEIVED_MEDIUM_OPTIONS: { value: ReceivedMedium; label: string }[] = [
  { value: "cash", label: "Cash" },
  { value: "bkash", label: "bKash" },
  { value: "bank", label: "Bank" },
  { value: "cheque", label: "Cheque" },
  { value: "old_balance", label: "Old Balance" },
  { value: "other", label: "Other" },
];

export function expenseTypeLabel(type: ExpenseType): string {
  return EXPENSE_TYPE_OPTIONS.find((o) => o.value === type)?.label ?? type;
}

export function addLineLabel(type: ExpenseType): string {
  const map: Record<ExpenseType, string> = {
    material: "Add Another Material",
    transport: "Add Another Transport",
    accessories: "Add Another Accessory",
    manpower: "Add Another Person",
    fooding: "Add Another Fooding Item",
    hotel: "Add Another Hotel Expense",
    others: "Add Another Item",
  };
  return map[type];
}
