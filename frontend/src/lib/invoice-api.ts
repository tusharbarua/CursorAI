import api from "@/lib/api";

export async function fetchInvoicePdfBlob(
  invoiceId: number,
  download = false
): Promise<Blob> {
  const endpoint = download
    ? `/sales/invoices/${invoiceId}/pdf`
    : `/sales/invoices/${invoiceId}/preview`;

  const { data } = await api.get(endpoint, { responseType: "blob" });
  return data as Blob;
}

export async function fetchChallanPdfBlob(challanId: number): Promise<Blob> {
  const { data } = await api.get(`/sales/delivery-challans/${challanId}/pdf`, {
    responseType: "blob",
  });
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
