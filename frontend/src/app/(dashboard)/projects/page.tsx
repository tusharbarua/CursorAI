"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import { ProjectDashboardWidgets } from "@/components/projects/project-dashboard-widgets";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Project, ProjectDashboard, ProjectStatus } from "@/types/projects";

export default function ProjectsPage() {
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);

  const { data: dashboard } = useQuery({
    queryKey: ["projects-dashboard"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProjectDashboard>>("/projects/dashboard");
      return res.data;
    },
  });

  const { data, isLoading } = useQuery({
    queryKey: ["projects", search, status, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: {
          search: search || undefined,
          status: status === "all" ? undefined : status,
          page,
          per_page: 20,
        },
      });
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Projects"
        description="Solar EPC lifecycle hub — stages, BOM, field ops, billing & net metering"
      />

      <ProjectDashboardWidgets data={dashboard} />

      <div className="grid gap-4 md:grid-cols-2">
        <Link href="/projects/certificates">
          <Card className="h-full transition-colors hover:border-emerald-500/50 hover:bg-muted/30">
            <CardHeader>
              <CardTitle className="text-lg">Certificates</CardTitle>
              <CardDescription>
                Issue official solar installation certificates with QR verification
              </CardDescription>
            </CardHeader>
          </Card>
        </Link>
        <Link href="/projects/expenses">
          <Card className="h-full transition-colors hover:border-red-500/50 hover:bg-muted/30">
            <CardHeader>
              <CardTitle className="text-lg">Expense Tracking</CardTitle>
              <CardDescription>
                Field expense and payment tracking for sales and engineering teams
              </CardDescription>
            </CardHeader>
          </Card>
        </Link>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput value={search} onChange={setSearch} placeholder="Search projects…" />
        <Select value={status} onValueChange={(v) => { setStatus(v); setPage(1); }}>
          <SelectTrigger className="w-40">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {(["planning", "active", "on_hold", "completed", "cancelled"] as ProjectStatus[]).map((s) => (
              <SelectItem key={s} value={s}>{s.replace(/_/g, " ")}</SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Project</TableHead>
              <TableHead>Customer</TableHead>
              <TableHead>Stage</TableHead>
              <TableHead>Capacity</TableHead>
              <TableHead>Target</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Contract</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={9} className="text-center text-muted-foreground">Loading…</TableCell>
              </TableRow>
            )}
            {data?.data?.map((p) => (
              <TableRow key={p.id}>
                <TableCell className="font-mono text-sm">{p.project_code}</TableCell>
                <TableCell className="max-w-xs truncate font-medium">{p.name}</TableCell>
                <TableCell>{p.customer?.name ?? "—"}</TableCell>
                <TableCell className="capitalize text-sm text-muted-foreground">
                  {p.current_stage.replace(/_/g, " ")}
                </TableCell>
                <TableCell>{p.capacity_kw ? `${p.capacity_kw} kW` : "—"}</TableCell>
                <TableCell>
                  {p.target_completion_date ? formatDate(p.target_completion_date) : "—"}
                </TableCell>
                <TableCell>
                  <Badge variant="outline" className="capitalize">{p.status}</Badge>
                </TableCell>
                <TableCell className="text-right tabular-nums">{formatBdt(p.contract_value)}</TableCell>
                <TableCell className="text-right">
                  <Button variant="ghost" size="sm" asChild>
                    <Link href={`/projects/${p.id}`}>Open</Link>
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data?.meta && <PaginationBar meta={data.meta} onPageChange={setPage} />}
    </div>
  );
}
