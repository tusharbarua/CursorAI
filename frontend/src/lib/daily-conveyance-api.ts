import api from "@/lib/api";
import { composeZeroCostRemarks } from "@/lib/daily-conveyance-zero-cost";
import type { ApiSuccessResponse } from "@/types/api";

const base = "/reporting/daily-conveyance";

export type TransportMeans = "cng" | "uber" | "bus" | "train" | "other";
export type ConveyanceStatus = "draft" | "submitted" | "approved" | "rejected" | "locked";
export type NetLabel = "due_to_employee" | "excess_advance" | "balanced";

export interface DailyConveyanceEmployee {
  id: number;
  name: string;
  employee_code?: string | null;
  designation?: string | null;
  department?: string | null;
  roles?: string[];
}

export interface DailyConveyanceReportSummary {
  id?: number | null;
  status?: ConveyanceStatus | string | null;
  rejection_reason?: string | null;
  submitted_at?: string | null;
  approved_at?: string | null;
}

export interface DailyConveyanceDashboard {
  report: DailyConveyanceReportSummary | null;
  employee: DailyConveyanceEmployee;
  year: number;
  month: number;
  month_label: string;
  status: ConveyanceStatus;
  monthly_total: number;
  monthly_conveyance_total: number;
  monthly_food_total: number;
  monthly_miscellaneous_total: number;
  monthly_gross_total: number;
  monthly_advance_total: number;
  monthly_net_position: number;
  monthly_due_to_employee: number;
  monthly_excess_advance: number;
  monthly_net_label: NetLabel;
  entry_count: number;
  day_summary_count?: number;
  independence_note?: string;
  can_edit: boolean;
  can_submit: boolean;
  can_approve: boolean;
  can_reject: boolean;
  can_lock: boolean;
  can_unlock: boolean;
  can_download: boolean;
  can_view_all: boolean;
  rejection_reason?: string | null;
  submitted_at?: string | null;
  approved_at?: string | null;
  earliest_year: number;
  earliest_month: number;
}

export interface DailyConveyanceEntry {
  id: number;
  serial: number;
  conveyance_date: string;
  date_label: string;
  started_from: string;
  departure_time: string;
  departure_time_label: string;
  destination: string;
  arrival_time: string;
  arrival_time_label: string;
  transport_means: TransportMeans;
  other_transport_means?: string | null;
  means_label: string;
  amount: number;
  remarks?: string | null;
}

export interface DailyConveyanceGroup {
  date: string;
  date_label: string;
  daily_total: number;
  daily_conveyance_total: number;
  daily_food_cost: number;
  daily_miscellaneous_cost: number;
  daily_gross_cost: number;
  daily_advance_received: number;
  daily_net_position: number;
  daily_due_to_employee: number;
  daily_excess_advance: number;
  daily_net_label: NetLabel;
  miscellaneous_description?: string | null;
  advance_reference?: string | null;
  day_remarks?: string | null;
  day_summary_id?: number | null;
  entries: DailyConveyanceEntry[];
}

export interface DailyConveyanceEntriesResponse {
  groups: DailyConveyanceGroup[];
  monthly_total: number;
  monthly_conveyance_total: number;
  monthly_food_total: number;
  monthly_miscellaneous_total: number;
  monthly_gross_total: number;
  monthly_advance_total: number;
  monthly_net_position: number;
  monthly_due_to_employee: number;
  monthly_excess_advance: number;
  monthly_net_label: NetLabel;
  entry_count: number;
  independence_note?: string;
}

export interface DaySummaryInput {
  conveyance_date: string;
  food_cost: number;
  miscellaneous_cost: number;
  miscellaneous_description?: string | null;
  advance_received: number;
  advance_reference?: string | null;
  remarks?: string | null;
}

export interface ConveyanceEntryInput {
  conveyance_date: string;
  started_from: string;
  departure_time: string;
  destination: string;
  arrival_time: string;
  transport_means: TransportMeans;
  other_transport_means?: string | null;
  amount: number | "";
  remarks?: string | null;
  /** UI-only preferred zero-cost reason; composed into remarks on submit. */
  zero_cost_reason?: string | null;
  /** UI-only free text when zero_cost_reason is "other". */
  zero_cost_other?: string | null;
}

export interface EmployeeMonthlySummaryRow {
  user_id: number;
  name: string;
  employee_code?: string | null;
  designation?: string | null;
  department?: string | null;
  roles?: string[];
  conveyance_total: number;
  food_total: number;
  miscellaneous_total: number;
  gross_total: number;
  advance_total: number;
  due_to_employee: number;
  excess_advance: number;
  net_position: number;
  net_label: NetLabel;
  entry_count: number;
  status: ConveyanceStatus | string;
  report_id?: number | null;
  submitted_at?: string | null;
}

export interface EmployeeMonthlySummariesResponse {
  rows: EmployeeMonthlySummaryRow[];
  year: number;
  month: number;
  independence_note: string;
}

export interface PeriodParams {
  user_id?: number;
  year: number;
  month: number;
}

async function readBlobText(blob: Blob): Promise<string> {
  try {
    return await blob.text();
  } catch {
    return "";
  }
}

async function assertPdfBlob(blob: Blob): Promise<Blob> {
  const header = new Uint8Array(await blob.slice(0, 5).arrayBuffer());
  const signature = String.fromCharCode(...header);
  if (signature === "%PDF-") {
    return new Blob([blob], { type: "application/pdf" });
  }

  const text = await readBlobText(blob);
  try {
    const parsed = JSON.parse(text) as { message?: string };
    throw new Error(parsed.message ?? "Failed to generate conveyance PDF");
  } catch (error) {
    if (error instanceof Error && error.message !== "Failed to generate conveyance PDF") {
      throw error;
    }
    throw new Error(text || "Failed to generate conveyance PDF");
  }
}

async function messageFromAxiosBlobError(error: unknown): Promise<string> {
  const maybe = error as {
    message?: string;
    response?: { data?: Blob | { message?: string }; status?: number };
  };
  const data = maybe.response?.data;
  if (data instanceof Blob) {
    const text = await readBlobText(data);
    try {
      const parsed = JSON.parse(text) as { message?: string };
      return parsed.message || text || "Failed to generate conveyance PDF";
    } catch {
      return text || maybe.message || "Failed to generate conveyance PDF";
    }
  }
  if (data && typeof data === "object" && "message" in data && typeof data.message === "string") {
    return data.message;
  }
  return maybe.message || "Failed to generate conveyance PDF";
}

function toHi(time: string): string {
  const trimmed = time.trim();
  if (/^\d{2}:\d{2}$/.test(trimmed)) return trimmed;
  if (/^\d{2}:\d{2}:\d{2}$/.test(trimmed)) return trimmed.slice(0, 5);
  return trimmed;
}

export function normalizeEntryPayload(row: ConveyanceEntryInput): Omit<
  ConveyanceEntryInput,
  "zero_cost_reason" | "zero_cost_other" | "amount"
> & { amount: number } {
  const amount = Number(row.amount);
  const remarks = composeZeroCostRemarks({
    amount,
    remarks: row.remarks,
    zero_cost_reason: row.zero_cost_reason,
    zero_cost_other: row.zero_cost_other,
  });

  return {
    conveyance_date: row.conveyance_date,
    started_from: row.started_from.trim(),
    destination: row.destination.trim(),
    departure_time: toHi(row.departure_time),
    arrival_time: toHi(row.arrival_time),
    transport_means: row.transport_means,
    other_transport_means:
      row.transport_means === "other"
        ? (row.other_transport_means?.trim() || null)
        : null,
    remarks,
    amount,
  };
}

export function normalizeDaySummaryPayload(row: DaySummaryInput): DaySummaryInput {
  return {
    conveyance_date: row.conveyance_date,
    food_cost: Number(row.food_cost) || 0,
    miscellaneous_cost: Number(row.miscellaneous_cost) || 0,
    miscellaneous_description: row.miscellaneous_description?.trim()
      ? row.miscellaneous_description.trim()
      : null,
    advance_received: Number(row.advance_received) || 0,
    advance_reference: row.advance_reference?.trim() ? row.advance_reference.trim() : null,
    remarks: row.remarks?.trim() ? row.remarks.trim() : null,
  };
}

/** Client-side live preview only — backend recalculates authoritative totals. */
export function previewDayTotals(
  conveyance: number,
  food: number,
  misc: number,
  advance: number
) {
  const conveyanceTotal = Math.round((conveyance + Number.EPSILON) * 100) / 100;
  const foodCost = Math.round((food + Number.EPSILON) * 100) / 100;
  const miscCost = Math.round((misc + Number.EPSILON) * 100) / 100;
  const advanceReceived = Math.round((advance + Number.EPSILON) * 100) / 100;
  const gross = Math.round((conveyanceTotal + foodCost + miscCost + Number.EPSILON) * 100) / 100;
  const net = Math.round((gross - advanceReceived + Number.EPSILON) * 100) / 100;
  return {
    conveyance_total: conveyanceTotal,
    food_cost: foodCost,
    miscellaneous_cost: miscCost,
    gross_cost: gross,
    advance_received: advanceReceived,
    net_position: net,
    due_to_employee: net > 0 ? net : 0,
    excess_advance: net < 0 ? Math.abs(net) : 0,
    net_label: (net > 0 ? "due_to_employee" : net < 0 ? "excess_advance" : "balanced") as NetLabel,
  };
}

export async function fetchDailyConveyanceDashboard(params: PeriodParams) {
  const { data } = await api.get<ApiSuccessResponse<DailyConveyanceDashboard>>(
    `${base}/dashboard`,
    { params }
  );
  return data.data;
}

export async function fetchDailyConveyanceEntries(params: PeriodParams) {
  const { data } = await api.get<ApiSuccessResponse<DailyConveyanceEntriesResponse>>(
    `${base}/entries`,
    { params }
  );
  return data.data;
}

export async function fetchDailyConveyanceEmployees(search?: string) {
  const { data } = await api.get<ApiSuccessResponse<DailyConveyanceEmployee[]>>(
    `${base}/employees`,
    { params: { search: search || undefined } }
  );
  return data.data;
}

export async function fetchEmployeeMonthlySummaries(params: {
  year: number;
  month: number;
  user_id?: number;
  status?: string;
  due_filter?: string;
  search?: string;
}) {
  const { data } = await api.get<ApiSuccessResponse<EmployeeMonthlySummariesResponse>>(
    `${base}/employee-summaries`,
    { params }
  );
  return data.data;
}

export async function createDailyConveyanceEntries(payload: {
  user_id?: number;
  entries: ConveyanceEntryInput[];
  day_summaries?: DaySummaryInput[];
}) {
  const { data } = await api.post<
    ApiSuccessResponse<{ entries: Array<{ id: number }>; count: number }>
  >(`${base}/entries`, {
    user_id: payload.user_id,
    entries: payload.entries.map(normalizeEntryPayload),
    day_summaries: (payload.day_summaries ?? []).map(normalizeDaySummaryPayload),
  });
  return data;
}

export async function updateDailyConveyanceEntry(
  id: number,
  payload: ConveyanceEntryInput & { day_summary?: DaySummaryInput | null }
) {
  const { day_summary, ...entry } = payload;
  const body: Record<string, unknown> = {
    ...normalizeEntryPayload(entry),
  };
  if (day_summary) {
    body.day_summary = normalizeDaySummaryPayload(day_summary);
  }
  const { data } = await api.put<ApiSuccessResponse<{ id: number }>>(
    `${base}/entries/${id}`,
    body
  );
  return data;
}

export async function deleteDailyConveyanceEntry(id: number) {
  const { data } = await api.delete<ApiSuccessResponse<null>>(`${base}/entries/${id}`);
  return data;
}

export async function submitDailyConveyanceReport(payload: { year: number; month: number }) {
  const { data } = await api.post<ApiSuccessResponse<{ id: number; status: string }>>(
    `${base}/submit`,
    payload
  );
  return data;
}

export async function approveDailyConveyanceReport(reportId: number) {
  const { data } = await api.post<ApiSuccessResponse<{ id: number; status: string }>>(
    `${base}/reports/${reportId}/approve`
  );
  return data;
}

export async function rejectDailyConveyanceReport(reportId: number, reason: string) {
  const { data } = await api.post<ApiSuccessResponse<{ id: number; status: string }>>(
    `${base}/reports/${reportId}/reject`,
    { reason }
  );
  return data;
}

export async function unlockDailyConveyanceReport(reportId: number) {
  const { data } = await api.post<ApiSuccessResponse<{ id: number; status: string }>>(
    `${base}/reports/${reportId}/unlock`
  );
  return data;
}

export async function lockDailyConveyanceReport(reportId: number) {
  const { data } = await api.post<ApiSuccessResponse<{ id: number; status: string }>>(
    `${base}/reports/${reportId}/lock`
  );
  return data;
}

export async function downloadDailyConveyancePdf(
  params: PeriodParams
): Promise<{ filename: string; bytes: number }> {
  try {
    const { data } = await api.get<Blob>(`${base}/pdf`, {
      params,
      responseType: "blob",
      timeout: 120000,
    });
    const blob = await assertPdfBlob(data as Blob);
    const filename = `Daily-Conveyance-${params.year}-${String(params.month).padStart(2, "0")}.pdf`;
    const url = URL.createObjectURL(blob);
    try {
      const link = document.createElement("a");
      link.href = url;
      link.download = filename;
      link.click();
    } finally {
      URL.revokeObjectURL(url);
    }
    return { filename, bytes: blob.size };
  } catch (error) {
    throw new Error(await messageFromAxiosBlobError(error));
  }
}
