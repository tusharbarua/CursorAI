import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";
import type {
  DailyExpenseRow,
  ExpenseDetailLine,
  ExpenseLineInput,
  ExpenseType,
  ProjectExpenseDashboard,
  ProjectExpenseNote,
  ReceivedDetailLine,
  ReceivedMedium,
} from "@/types/project-expenses";

const base = (projectId: number) => `/projects/${projectId}/expense-tracking`;

function multipartConfig() {
  return {
    transformRequest: [
      (data: FormData, headers?: Record<string, string>) => {
        if (headers) {
          delete headers["Content-Type"];
        }
        return data;
      },
    ],
  };
}

export function attachmentPreviewUrl(projectId: number, attachmentId: number) {
  const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? "/api/v1";
  return `${apiUrl}${base(projectId)}/attachments/${attachmentId}/preview`;
}

export function attachmentDownloadUrl(projectId: number, attachmentId: number) {
  const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? "/api/v1";
  return `${apiUrl}${base(projectId)}/attachments/${attachmentId}/download`;
}

export async function fetchAttachmentBlob(projectId: number, attachmentId: number, download = false) {
  const url = download
    ? attachmentDownloadUrl(projectId, attachmentId)
    : attachmentPreviewUrl(projectId, attachmentId);
  const token = typeof window !== "undefined" ? localStorage.getItem("alektra_auth_token") : null;
  const response = await fetch(url, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!response.ok) throw new Error("Could not load attachment");
  return response.blob();
}

export async function fetchExpenseDashboard(
  projectId: number,
  params?: { from?: string; to?: string }
) {
  const { data } = await api.get<ApiSuccessResponse<ProjectExpenseDashboard>>(
    `${base(projectId)}/dashboard`,
    { params }
  );
  return data.data;
}

export async function fetchDailyTable(
  projectId: number,
  params?: { from?: string; to?: string }
) {
  const { data } = await api.get<ApiSuccessResponse<DailyExpenseRow[]>>(
    `${base(projectId)}/daily`,
    { params }
  );
  return data.data;
}

export async function fetchExpenseDetails(projectId: number, date: string) {
  const { data } = await api.get<ApiSuccessResponse<ExpenseDetailLine[]>>(
    `${base(projectId)}/daily/${date}/expenses`
  );
  return data.data;
}

export async function fetchReceivedDetails(projectId: number, date: string) {
  const { data } = await api.get<ApiSuccessResponse<ReceivedDetailLine[]>>(
    `${base(projectId)}/daily/${date}/received`
  );
  return data.data;
}

export async function createExpense(
  projectId: number,
  payload: {
    entry_date: string;
    expense_type: ExpenseType;
    remarks?: string;
    status?: "draft" | "submitted";
    lines: ExpenseLineInput[];
    force?: boolean;
    client_request_id?: string;
  }
) {
  const form = new FormData();
  form.append("entry_date", payload.entry_date);
  form.append("expense_type", payload.expense_type);
  if (payload.remarks) form.append("remarks", payload.remarks);
  form.append("status", payload.status ?? "submitted");
  if (payload.client_request_id) form.append("client_request_id", payload.client_request_id);
  payload.lines.forEach((line, i) => {
    if (line.person_name) form.append(`lines[${i}][person_name]`, line.person_name);
    form.append(`lines[${i}][description]`, line.description);
    form.append(`lines[${i}][amount]`, String(line.amount));
    if (line.receipt) form.append(`line_receipts[${i}]`, line.receipt);
  });
  if (payload.force) form.append("force", "1");

  const { data } = await api.post(`${base(projectId)}/expenses`, form, multipartConfig());
  return data;
}

export async function createReceived(
  projectId: number,
  payload: {
    entry_date: string;
    amount: number;
    medium: ReceivedMedium;
    reference_no?: string;
    remarks?: string;
    receipt?: File | null;
    client_request_id?: string;
  }
) {
  const form = new FormData();
  form.append("entry_date", payload.entry_date);
  form.append("amount", String(payload.amount));
  form.append("medium", payload.medium);
  if (payload.reference_no) form.append("reference_no", payload.reference_no);
  if (payload.remarks) form.append("remarks", payload.remarks);
  if (payload.client_request_id) form.append("client_request_id", payload.client_request_id);
  if (payload.receipt) form.append("receipt", payload.receipt);

  const { data } = await api.post(`${base(projectId)}/received`, form, multipartConfig());
  return data;
}

export async function upsertProgress(
  projectId: number,
  payload: { entry_date: string; progress_percent: number; remarks?: string }
) {
  const { data } = await api.post<ApiSuccessResponse<unknown>>(
    `${base(projectId)}/progress`,
    payload
  );
  return data.data;
}

export async function saveNote(projectId: number, note: string, noteId?: number) {
  if (noteId) {
    const { data } = await api.put<ApiSuccessResponse<ProjectExpenseNote>>(
      `${base(projectId)}/notes/${noteId}`,
      { note }
    );
    return data.data;
  }
  const { data } = await api.post<ApiSuccessResponse<ProjectExpenseNote>>(
    `${base(projectId)}/notes`,
    { note }
  );
  return data.data;
}

export async function deleteNote(projectId: number, noteId: number) {
  await api.delete(`${base(projectId)}/notes/${noteId}`);
}

export async function generateExpensePdf(
  projectId: number,
  params?: { from?: string; to?: string }
) {
  const { data } = await api.post<ApiSuccessResponse<{ id: number; report_no: string; pdf_url: string }>>(
    `${base(projectId)}/reports`,
    params ?? {}
  );
  return data.data;
}

export function expensePdfUrl(projectId: number, reportId: number) {
  const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? "/api/v1";
  return `${apiUrl}/projects/${projectId}/expense-tracking/reports/${reportId}/pdf`;
}

export async function exportExpenseCsv(projectId: number, params?: { from?: string; to?: string }) {
  const response = await api.get(`${base(projectId)}/export`, {
    params,
    responseType: "blob",
  });
  return response.data as Blob;
}
