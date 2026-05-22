import api from "@/lib/api";

export async function fetchPurchaseOrderPdfBlob(
  poId: number,
  download = false
): Promise<Blob> {
  const endpoint = download
    ? `/procurement/purchase-orders/${poId}/pdf`
    : `/procurement/purchase-orders/${poId}/preview`;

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
