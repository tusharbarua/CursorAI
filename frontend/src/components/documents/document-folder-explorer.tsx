"use client";

import { FileText, Folder, Image } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import type { DocumentFolder, ProjectDocument } from "@/types/documents";

function FileIcon({ mime }: { mime?: string | null }) {
  if (mime?.startsWith("image/")) return <Image className="h-4 w-4 text-blue-500" />;
  return <FileText className="h-4 w-4 text-red-500" />;
}

export function DocumentFolderExplorer({
  folders,
  documents,
  onSelect,
  selectedId,
}: {
  folders: DocumentFolder[];
  documents: ProjectDocument[];
  onSelect: (doc: ProjectDocument) => void;
  selectedId?: number;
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
        <table className="w-full text-sm">
          <thead>
            <tr className="border-b text-left text-muted-foreground">
              <th className="p-3">Name</th>
              <th className="p-3">Category</th>
              <th className="p-3">Version</th>
              <th className="p-3">Status</th>
            </tr>
          </thead>
          <tbody>
            {documents.map((doc) => (
              <tr
                key={doc.id}
                className={`cursor-pointer border-b hover:bg-muted/30 ${
                  selectedId === doc.id ? "bg-emerald-50/50" : ""
                }`}
                onClick={() => onSelect(doc)}
              >
                <td className="flex items-center gap-2 p-3">
                  <FileIcon mime={doc.mime_type} />
                  <span className="truncate font-medium">{doc.name}</span>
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
              </tr>
            ))}
            {documents.length === 0 && (
              <tr>
                <td colSpan={4} className="p-6 text-center text-muted-foreground">
                  No documents uploaded yet
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
