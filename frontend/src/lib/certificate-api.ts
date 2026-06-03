import api from "@/lib/api";

export async function downloadInstallationCertificatePdf(certificateId: number): Promise<Blob> {
  const { data } = await api.get(`/projects/installation-certificates/${certificateId}/pdf`, {
    responseType: "blob",
  });
  return data;
}
