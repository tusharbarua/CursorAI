import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";
import type {
  BundleGenerateResponse,
  BundleJobStatus,
  BundleType,
  ProjectDocument,
  SignedUrlResponse,
} from "@/types/documents";

export async function fetchSignedDocumentUrl(
  projectId: number,
  documentId: number,
  mode: "preview" | "download"
): Promise<SignedUrlResponse> {
  const endpoint =
    mode === "preview"
      ? `/projects/${projectId}/documents/${documentId}/preview`
      : `/projects/${projectId}/documents/${documentId}/download`;

  const { data: res } = await api.get<ApiSuccessResponse<SignedUrlResponse>>(endpoint);
  return res.data;
}

export function triggerSignedDownload(signed: SignedUrlResponse): void {
  const anchor = document.createElement("a");
  anchor.href = signed.url;
  anchor.target = "_blank";
  anchor.rel = "noopener noreferrer";
  if (signed.filename) {
    anchor.download = signed.filename;
  }
  document.body.appendChild(anchor);
  anchor.click();
  document.body.removeChild(anchor);
}

export async function generateDocumentBundle(
  projectId: number,
  type: BundleType,
  async = true
): Promise<BundleGenerateResponse> {
  const { data: res } = await api.post<ApiSuccessResponse<BundleGenerateResponse>>(
    `/projects/${projectId}/document-bundles/generate`,
    { type, async }
  );
  return res.data;
}

export async function fetchBundleJobStatus(
  projectId: number,
  jobToken: string
): Promise<BundleJobStatus> {
  const { data: res } = await api.get<ApiSuccessResponse<BundleJobStatus>>(
    `/projects/${projectId}/document-bundles/jobs/${jobToken}`
  );
  return res.data;
}

export async function downloadDocumentBundle(
  projectId: number,
  token: string,
  filename: string
): Promise<void> {
  const { data } = await api.get<Blob>(
    `/projects/${projectId}/document-bundles/${token}/download`,
    { responseType: "blob" }
  );

  const url = URL.createObjectURL(data);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  document.body.appendChild(anchor);
  anchor.click();
  document.body.removeChild(anchor);
  URL.revokeObjectURL(url);
}

export async function uploadProjectDocuments(
  projectId: number,
  files: File[],
  category: string,
  onProgress?: (percent: number) => void
): Promise<ProjectDocument[]> {
  const form = new FormData();
  files.forEach((file) => form.append("files[]", file));
  form.append("category", category);

  const { data: res } = await api.post<ApiSuccessResponse<ProjectDocument[]>>(
    `/projects/${projectId}/documents`,
    form,
    {
      headers: { "Content-Type": "multipart/form-data" },
      onUploadProgress: (event) => {
        if (!event.total || !onProgress) return;
        onProgress(Math.round((event.loaded / event.total) * 100));
      },
    }
  );

  return res.data;
}

export async function deleteProjectDocument(
  projectId: number,
  documentId: number
): Promise<void> {
  await api.delete(`/projects/${projectId}/documents/${documentId}`);
}

export async function deleteProjectDocument(
  projectId: number,
  documentId: number
): Promise<void> {
  await api.delete(`/projects/${projectId}/documents/${documentId}`);
}
