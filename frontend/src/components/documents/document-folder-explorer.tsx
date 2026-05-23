"use client";

import {
  Download,
  Eye,
  File,
  FileImage,
  FileSpreadsheet,
  FileText,
  Folder,
  Trash2,
} from "lucide-react";
import { PermissionGate } from "@/components/auth/permission-gate";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/shared/empty-state";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import type { DocumentFolder, ProjectDocument } from "@/types/documents";

function FileIcon({ mime }: { mime?: string | null }) {
  if (mime?.startsWith("image/")) return <FileImage className="h-4 w-4 text-blue-500" />;
  if (mime === "application/pdf") return <FileText className="h-4 w-4 text-red-500" />;
  if (mime?.includes("spreadsheet") || mime?.includes("excel")) {
    return <FileSpreadsheet className="h-4 w-4 text-emerald-600" />;
  }
  return <File className="h-4 w-4 text-muted-foreground" />;
}

export function DocumentFolderExplorer({
  folders,
  documents,
  onPreview,
  onDownload,
  onDelete,
  selectedId,
  downloadingId,
  deletingId,
}: {
  folders: DocumentFolder[];
  documents: ProjectDocument[];
  onPreview: (doc: ProjectDocument) => void;
  onDownload: (doc: ProjectDocument) => void;
  onDelete?: (doc: ProjectDocument) => void;
  selectedId?: number;
  downloadingId?: number | null;
  deletingId?: number | null;
}) {
  return (
    <div className="grid gap-4 lg:grid-cols-4">
      <div className="rounded-lg border p-3 lg:col-span-1">
        <p className="mb-2 text-xs font-semibold uppercase text-muted-foreground">Folders</p>
        <ul className="space-y-1 text-sm">
          {folders.map((f) => (
            <li key={f.id} className="flex items-center gap-2 rounded px-2 py-1 hover:bg-muted/50">
              <Folder className="h-4 w-4 text-amber-500" />
              {f.name}
            </li>
          ))}
          {folders.length === 0 && (
            <li className="text-muted-foreground">Default project folders</li>
          )}
        </ul>
      </div>
      <div className="rounded-lg border lg:col-span-3">
        {documents.length === 0 ? (
          <EmptyState
            title="No documents uploaded yet"
            description="Upload engineering drawings, compliance files, or site photos from the Upload tab."
          />
        ) : (
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b text-left text-muted-foreground">
                <th className="p-3">Name</th>
                <th className="p-3">Category</th>
                <th className="p-3">Version</th>
                <th className="p-3">Status</th>
                <th className="p-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {documents.map((doc) => (
                <tr
                  key={doc.id}
                  className={`border-b hover:bg-muted/30 ${
                    selectedId === doc.id ? "bg-emerald-50/50" : ""
                  }`}
                >
                  <td className="p-3">
                    <div className="flex items-center gap-2">
                      <FileIcon mime={doc.mime_type} />
                      <button
                        type="button"
                        className="truncate text-left font-medium hover:underline"
                        onClick={() => onPreview(doc)}
                      >
                        {doc.name}
                      </button>
                    </div>
                  </td>
                  <td className="p-3">{doc.category_label ?? "—"}</td>
                  <td className="p-3 font-mono text-xs">v{doc.current_version}</td>
                  <td className="p-3">
                    {doc.drawing_status && (
                      <Badge variant="outline" className="capitalize text-xs">
                        {doc.drawing_status.replace(/_/g, " ")}
                      </Badge>
                    )}
                    {doc.is_archived && <Badge variant="secondary">Archived</Badge>}
                  </td>
                  <td className="p-3">
                    <div className="flex justify-end gap-1">
                      <Button size="sm" variant="ghost" onClick={() => onPreview(doc)}>
                        <Eye className="size-4" />
                      </Button>
                      <Button
                        size="sm"
                        variant="ghost"
                        disabled={downloadingId === doc.id}
                        onClick={() => onDownload(doc)}
                      >
                        <Download className="size-4" />
                      </Button>
                      {onDelete && (
                        <PermissionGate action={ACTION_PERMISSIONS.document.delete}>
                          <Button
                            size="sm"
                            variant="ghost"
                            disabled={deletingId === doc.id}
                            onClick={() => onDelete(doc)}
                          >
                            <Trash2 className="size-4 text-red-500" />
                          </Button>
                        </PermissionGate>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
}
