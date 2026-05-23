"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { FileText, Search } from "lucide-react";
import { PermissionGuard } from "@/components/auth/permission-guard";
import { PageHeader } from "@/components/shared/page-header";
import { EmptyState } from "@/components/shared/empty-state";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { ProjectDocument } from "@/types/documents";
import type { Project } from "@/types/projects";
import { useState } from "react";

export default function DocumentsHubPage() {
  const [search, setSearch] = useState("");

  const { data: searchResults, isLoading: searchLoading } = useQuery({
    queryKey: ["documents-search", search],
    queryFn: async () => {
      if (!search.trim()) return [];
      const { data: res } = await api.get<ApiSuccessResponse<ProjectDocument[]>>("/documents/search", {
        params: { q: search },
      });
      return res.data;
    },
    enabled: search.trim().length >= 2,
  });

  const { data: projects, isLoading: projectsLoading } = useQuery({
    queryKey: ["projects-recent"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: { per_page: 10, sort: "-updated_at" },
      });
      return res.data;
    },
  });

  return (
    <PermissionGuard permission="documents.documents.view">
      <div className="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
          title="Documents"
          description="Engineering drawings, compliance files, site media, and submission packages"
        />

        <div className="flex max-w-lg items-center gap-2">
          <SearchInput value={search} onChange={setSearch} placeholder="Global document search…" />
          <Search className="h-4 w-4 text-muted-foreground" />
        </div>

        {search.trim().length >= 2 && searchLoading && <Skeleton className="h-32 w-full" />}

        {searchResults && searchResults.length > 0 && (
          <div className="rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Document</TableHead>
                  <TableHead>Category</TableHead>
                  <TableHead>Project</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {searchResults.map((doc) => (
                  <TableRow key={doc.id}>
                    <TableCell>{doc.name}</TableCell>
                    <TableCell>{doc.category_label ?? "—"}</TableCell>
                    <TableCell>
                      <Button variant="link" className="h-auto p-0" asChild>
                        <Link href={`/projects/${doc.project_id}/documents`}>Open center</Link>
                      </Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}

        {search.trim().length >= 2 && !searchLoading && searchResults?.length === 0 && (
          <EmptyState title="No documents matched your search" />
        )}

        <div>
          <h2 className="mb-3 text-sm font-semibold">Recent projects</h2>
          {projectsLoading ? (
            <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
              {Array.from({ length: 3 }).map((_, i) => (
                <Skeleton key={i} className="h-24 w-full" />
              ))}
            </div>
          ) : (
            <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
              {projects?.map((p) => (
                <Link
                  key={p.id}
                  href={`/projects/${p.id}/documents`}
                  className="flex items-start gap-3 rounded-lg border p-4 transition-colors hover:border-emerald-500/50 hover:bg-muted/30"
                >
                  <FileText className="mt-0.5 h-5 w-5 text-emerald-600" />
                  <div>
                    <p className="font-medium">{p.name}</p>
                    <p className="text-xs text-muted-foreground">{p.project_code}</p>
                  </div>
                </Link>
              ))}
            </div>
          )}
        </div>
      </div>
    </PermissionGuard>
  );
}
