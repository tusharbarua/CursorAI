"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { BundleExportPanel } from "@/components/documents/bundle-export-panel";
import { DocumentFolderExplorer } from "@/components/documents/document-folder-explorer";
import { DocumentPreviewModal } from "@/components/documents/document-preview-modal";
import { DocumentUploadManager } from "@/components/documents/document-upload-manager";
import { DocumentVersionHistory } from "@/components/documents/document-version-history";
import { MediaGallery } from "@/components/documents/media-gallery";
import { NetMeteringChecklistDashboard } from "@/components/documents/net-metering-checklist-dashboard";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";
import type {
  BundleType,
  DocumentFolder,
  DocumentVersion,
  MediaAlbum,
  ProjectDocument,
  ProjectDocumentChecklist,
} from "@/types/documents";
import type { Project } from "@/types/projects";

export default function ProjectDocumentsPage() {
  const params = useParams();
  const projectId = Number(params.id);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState("files");
  const [search, setSearch] = useState("");
  const [selected, setSelected] = useState<ProjectDocument | null>(null);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);

  const { data: project } = useQuery({
    queryKey: ["project", projectId],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Project>>(`/projects/${projectId}`);
      return res.data;
    },
  });

  const { data: documents } = useQuery({
    queryKey: ["project-documents", projectId, search],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProjectDocument[]>>(
        `/projects/${projectId}/documents`,
        { params: { search: search || undefined } }
      );
      return res.data;
    },
  });

  const { data: folders } = useQuery({
    queryKey: ["project-document-folders", projectId],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<DocumentFolder[]>>(
        `/projects/${projectId}/document-folders`
      );
      return res.data;
    },
  });

  const { data: checklist } = useQuery({
    queryKey: ["project-checklist", projectId],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProjectDocumentChecklist[]>>(
        `/projects/${projectId}/checklists/net-metering`
      );
      return res.data;
    },
  });

  const { data: albums } = useQuery({
    queryKey: ["project-media-albums", projectId],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<MediaAlbum[]>>(
        `/projects/${projectId}/media-albums`
      );
      return res.data;
    },
    enabled: tab === "gallery",
  });

  const { data: versions } = useQuery({
    queryKey: ["document-versions", projectId, selected?.id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<DocumentVersion[]>>(
        `/projects/${projectId}/documents/${selected!.id}/versions`
      );
      return res.data;
    },
    enabled: !!selected && tab === "files",
  });

  const uploadMutation = useMutation({
    mutationFn: async ({ files, category }: { files: File[]; category: string }) => {
      const form = new FormData();
      files.forEach((f) => form.append("files[]", f));
      form.append("category", category);
      await api.post(`/projects/${projectId}/documents`, form, {
        headers: { "Content-Type": "multipart/form-data" },
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["project-documents", projectId] });
      queryClient.invalidateQueries({ queryKey: ["project-checklist", projectId] });
      toast.success("Documents uploaded");
    },
    onError: () => toast.error("Upload failed"),
  });

  const restoreVersionMutation = useMutation({
    mutationFn: (versionId: number) =>
      api.post(`/projects/${projectId}/documents/${selected!.id}/versions/${versionId}/restore`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["document-versions", projectId, selected?.id] });
      queryClient.invalidateQueries({ queryKey: ["project-documents", projectId] });
      toast.success("Version restored");
    },
  });

  const bundleMutation = useMutation({
    mutationFn: async (type: BundleType) => {
      const { data: res } = await api.post<ApiSuccessResponse<{ download_url: string; token: string }>>(
        `/projects/${projectId}/document-bundles/generate`,
        { bundle_type: type }
      );
      return res.data;
    },
  });

  const openPreview = async (doc: ProjectDocument) => {
    setSelected(doc);
    setPreviewOpen(true);
    try {
      const { data } = await api.get(`/projects/${projectId}/documents/${doc.id}/preview`, {
        responseType: "blob",
      });
      setPreviewUrl(URL.createObjectURL(data as Blob));
    } catch {
      setPreviewUrl(null);
    }
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Document center"
        description={project ? `${project.project_code} — engineering & compliance repository` : "Loading…"}
      >
        <Button variant="outline" asChild>
          <Link href={`/projects/${projectId}`}>Back to project</Link>
        </Button>
      </PageHeader>

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList className="flex flex-wrap h-auto">
          <TabsTrigger value="files">Files</TabsTrigger>
          <TabsTrigger value="upload">Upload</TabsTrigger>
          <TabsTrigger value="checklist">Net metering checklist</TabsTrigger>
          <TabsTrigger value="gallery">Photo gallery</TabsTrigger>
          <TabsTrigger value="bundles">Bundle export</TabsTrigger>
        </TabsList>

        <TabsContent value="files" className="space-y-4">
          <Input
            placeholder="Search documents…"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="max-w-md"
          />
          <DocumentFolderExplorer
            folders={folders ?? []}
            documents={documents ?? []}
            selectedId={selected?.id}
            onSelect={openPreview}
          />
          {selected && versions && (
            <div className="rounded-lg border p-4">
              <h3 className="mb-3 text-sm font-semibold">Version history — {selected.name}</h3>
              <DocumentVersionHistory
                versions={versions}
                onRestore={(id) => restoreVersionMutation.mutate(id)}
                restoring={restoreVersionMutation.isPending}
              />
            </div>
          )}
        </TabsContent>

        <TabsContent value="upload">
          <DocumentUploadManager
            loading={uploadMutation.isPending}
            onUpload={async (files, category) => {
              await uploadMutation.mutateAsync({ files, category });
            }}
          />
        </TabsContent>

        <TabsContent value="checklist">
          <NetMeteringChecklistDashboard items={checklist ?? []} />
        </TabsContent>

        <TabsContent value="gallery">
          <MediaGallery albums={albums ?? []} />
        </TabsContent>

        <TabsContent value="bundles">
          <div className="max-w-md">
            <BundleExportPanel
              loading={bundleMutation.isPending}
              onGenerate={async (type) => bundleMutation.mutateAsync(type)}
            />
          </div>
        </TabsContent>
      </Tabs>

      <DocumentPreviewModal
        document={selected}
        open={previewOpen}
        onOpenChange={setPreviewOpen}
        previewUrl={previewUrl}
      />
    </div>
  );
}
