import api from "@/lib/api";

function isPdfBlob(blob: Blob): boolean {
  return blob.type.includes("pdf") || blob.type === "application/octet-stream";
}

async function readBlobText(blob: Blob): Promise<string> {
  try {
    return await blob.text();
  } catch {
    return "";
  }
}

export async function fetchQuotationPdfBlob(
  quotationId: number,
  download = false,
  options?: { reissue?: boolean }
): Promise<Blob> {
  const endpoint = download
    ? `/sales/quotations/${quotationId}/pdf`
    : `/sales/quotations/${quotationId}/preview`;

  const { data } = await api.get<Blob>(endpoint, {
    responseType: "blob",
    timeout: 120000,
    params: download && options?.reissue ? { reissue: 1 } : undefined,
  });

  const blob = data as Blob;

  if (!isPdfBlob(blob)) {
    const text = await readBlobText(blob);
    try {
      const parsed = JSON.parse(text) as { message?: string };
      throw new Error(parsed.message ?? "Failed to generate quotation PDF");
    } catch (error) {
      if (error instanceof Error && error.message !== "Failed to generate quotation PDF") {
        throw error;
      }
      throw new Error(text || "Failed to generate quotation PDF");
    }
  }

  return blob;
}

export function openPdfBlob(blob: Blob, filename?: string) {
  const url = URL.createObjectURL(blob);
  if (filename) {
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
  } else {
    window.open(url, "_blank");
  }
}
