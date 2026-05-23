"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { PermissionGuard } from "@/components/auth/permission-guard";
import { PermissionGate } from "@/components/auth/permission-gate";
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
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import {
  deleteProjectDocument,
  fetchSignedDocumentUrl,
  triggerSignedDownload,
  uploadProjectDocuments,
} from "@/lib/documents-api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { withRetry } from "@/lib/api-retry";
import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";
import type {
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
  const [downloadingId, setDownloadingId] = useState<number | null>(null);
  const [deletingId, setDeletingId] = useState<number | null>(null);
  const canUploadDocuments = useCanPerformAction(ACTION_PERMISSIONS.document.upload);
  const canExportBundle = useCanPerformAction(ACTION_PERMISSIONS.document.bundle);

  const { data: project, isLoading: projectLoading } = useQuery({
    queryKey: ["project", projectId],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Project>>(`/projects/${projectId}`);
      return res.data;
    },
  });

  const { data: documents, isLoading: documentsLoading } = useQuery({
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

  const { data: albums, isLoading: albumsLoading } = useQuery({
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
    mutationFn: ({
      files,
      category,
      onProgress,
    }: {
      files: File[];
      category: string;
      onProgress?: (percent: number) => void;
    }) => uploadProjectDocuments(projectId, files, category, onProgress),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["project-documents", projectId] });
      queryClient.invalidateQueries({ queryKey: ["project-checklist", projectId] });
      queryClient.invalidateQueries({ queryKey: ["project-media-albums", projectId] });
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
    onError: () => toast.error("Failed to restore version"),
  });

  const deleteMutation = useMutation({
    mutationFn: (documentId: number) => deleteProjectDocument(projectId, documentId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["project-documents", projectId] });
      queryClient.invalidateQueries({ queryKey: ["project-checklist", projectId] });
      queryClient.invalidateQueries({ queryKey: ["project-media-albums", projectId] });
      setPreviewOpen(false);
      setSelected(null);
      toast.success("Document deleted");
    },
    onError: () => toast.error("Failed to delete document"),
  });

  useEffect(() => {
    if (tab === "upload" && !canUploadDocuments) setTab("files");
    if (tab === "bundles" && !canExportBundle) setTab("files");
  }, [tab, canUploadDocuments, canExportBundle]);

  const handleDelete = async (doc: ProjectDocument) => {
    if (!window.confirm(`Delete "${doc.name}"? This cannot be undone.`)) return;
    setDeletingId(doc.id);
    try {
      await deleteMutation.mutateAsync(doc.id);
    } finally {
      setDeletingId(null);
    }
  };

  const openPreview = (doc: ProjectDocument) => {
    setSelected(doc);
    setPreviewOpen(true);
  };

  const handleDownload = async (doc: ProjectDocument) => {
    setDownloadingId(doc.id);
    try {
      const signed = await withRetry(() =>
        fetchSignedDocumentUrl(projectId, doc.id, "download")
      );
      triggerSignedDownload(signed);
      toast.success("Download started");
    } catch {
      toast.error("Unable to fetch secure download link");
    } finally {
      setDownloadingId(null);
    }
  };

  return (
    <PermissionGuard permission="projects.documents.view">
      <div className="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
          title="Document center"
          description={
            projectLoading
              ? "Loading…"
              : project
                ? `${project.project_code} — engineering & compliance repository`
                : "Project documents"
          }
        >
          <Button variant="outline" asChild>
            <Link href={`/projects/${projectId}`}>Back to project</Link>
          </Button>
        </PageHeader>

        <Tabs value={tab} onValueChange={setTab}>
          <TabsList className="flex h-auto flex-wrap">
            <TabsTrigger value="files">Files</TabsTrigger>
            {canUploadDocuments && <TabsTrigger value="upload">Upload</TabsTrigger>}
            <TabsTrigger value="checklist">Net metering checklist</TabsTrigger>
            <TabsTrigger value="gallery">Photo gallery</TabsTrigger>
            {canExportBundle && <TabsTrigger value="bundles">Bundle export</TabsTrigger>}
          </TabsList>

          <TabsContent value="files" className="space-y-4">
            <Input
              placeholder="Search documents…"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="max-w-md"
            />
            {documentsLoading ? (
              <Skeleton className="h-64 w-full" />
            ) : (
              <DocumentFolderExplorer
                folders={folders ?? []}
                documents={documents ?? []}
                selectedId={selected?.id}
                downloadingId={downloadingId}
                deletingId={deletingId}
                onPreview={openPreview}
                onDownload={(doc) => void handleDownload(doc)}
                onDelete={(doc) => void handleDelete(doc)}
              />
            )}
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
            <PermissionGate action={ACTION_PERMISSIONS.document.upload}>
              <DocumentUploadManager
                loading={uploadMutation.isPending}
                onUpload={async (files, category, onProgress) => {
                  await uploadMutation.mutateAsync({ files, category, onProgress });
                }}
              />
            </PermissionGate>
          </TabsContent>

          <TabsContent value="checklist">
            <NetMeteringChecklistDashboard items={checklist ?? []} />
          </TabsContent>

          <TabsContent value="gallery">
            {albumsLoading ? (
              <Skeleton className="h-48 w-full" />
            ) : (
              <MediaGallery projectId={projectId} albums={albums ?? []} />
            )}
          </TabsContent>

          <TabsContent value="bundles">
            <PermissionGate action={ACTION_PERMISSIONS.document.bundle}>
              <div className="max-w-md">
                <BundleExportPanel projectId={projectId} />
              </div>
            </PermissionGate>
          </TabsContent>
        </Tabs>

        <DocumentPreviewModal
          projectId={projectId}
          document={selected}
          open={previewOpen}
          onOpenChange={setPreviewOpen}
          onDelete={(doc) => void handleDelete(doc)}
          deleting={deletingId === selected?.id || deleteMutation.isPending}
        />
      </div>
    </PermissionGuard>
  );
}
