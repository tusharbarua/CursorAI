import api from "@/lib/api";
import { getResolvedApiBaseUrl } from "@/lib/api-base-url";

export function buildAccountingExportUrl(
  path: string,
  params?: Record<string, string | number | undefined | null>
): string {
  const base = getResolvedApiBaseUrl().replace(/\/$/, "");
  const normalizedPath = path.startsWith("/") ? path : `/${path}`;
  const search = new URLSearchParams();

  if (params) {
    for (const [key, value] of Object.entries(params)) {
      if (value !== undefined && value !== null && value !== "") {
        search.set(key, String(value));
      }
    }
  }

  const query = search.toString();
  return query ? `${base}${normalizedPath}?${query}` : `${base}${normalizedPath}`;
}

export async function downloadAccountingCsv(
  path: string,
  params: Record<string, string | number | undefined | null>,
  filename: string
): Promise<void> {
  const { data } = await api.get<Blob>(path, {
    params,
    responseType: "blob",
  });

  const blob = new Blob([data], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  anchor.click();
  URL.revokeObjectURL(url);
}

export function downloadClientCsv(
  headers: string[],
  rows: Array<Array<string | number | null | undefined>>,
  filename: string
): void {
  const escape = (value: string | number | null | undefined) => {
    const text = value == null ? "" : String(value);
    if (/[",\n]/.test(text)) {
      return `"${text.replace(/"/g, '""')}"`;
    }
    return text;
  };

  const csv = [headers.map(escape).join(","), ...rows.map((row) => row.map(escape).join(","))].join(
    "\n"
  );
  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  anchor.click();
  URL.revokeObjectURL(url);
}
