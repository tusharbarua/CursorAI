import api from "@/lib/api";

export async function fetchQuotationPdfBlob(
  quotationId: number,
  download = false
): Promise<Blob> {
  const endpoint = download
    ? `/sales/quotations/${quotationId}/pdf`
    : `/sales/quotations/${quotationId}/preview`;

  const { data } = await api.get(endpoint, { responseType: "blob" });
  return data as Blob;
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
