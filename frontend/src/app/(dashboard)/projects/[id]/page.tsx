"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useParams } from "next/navigation";
import { ArrowRight, Package } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { NetMeteringTrackerPanel } from "@/components/projects/net-metering-tracker-panel";
import { ProjectBomManager } from "@/components/projects/project-bom-manager";
import { ProjectFinancialWidgets } from "@/components/projects/project-financial-widgets";
import { ProjectKanbanBoard } from "@/components/projects/project-kanban-board";
import { ProjectProfitabilityPanel } from "@/components/projects/project-profitability-panel";
import { ProjectStageTimeline } from "@/components/projects/project-stage-timeline";
import { ProjectStageWorkflowPanel } from "@/components/projects/project-stage-workflow-panel";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { getApiErrorMessage } from "@/lib/api-error";
import { formatBdt, formatDate } from "@/lib/format";
import { useCanViewQuotationCosting } from "@/hooks/use-can-action";
import type { ApiSuccessResponse } from "@/types/api";
import type { KanbanBoard, Project, ProjectDashboardSummary, ProjectFinancialSummary } from "@/types/projects";

export default function ProjectDetailPage() {
  const params = useParams();
  const id = Number(params.id);
  const queryClient = useQueryClient();
  const [tab, setTab] = useState("overview");
  const canViewProfitability = useCanViewQuotationCosting();

  const { data: project, isLoading } = useQuery({
    queryKey: ["project", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Project>>(`/projects/${id}`);
      return res.data;
    },
  });

  const { data: dashboardSummary } = useQuery({
    queryKey: ["project-dashboard-summary", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProjectDashboardSummary>>(
        `/projects/${id}/dashboard-summary`
      );
      return res.data;
    },
  });

  const { data: financials } = useQuery({
    queryKey: ["project-financials", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProjectFinancialSummary>>(
        `/projects/${id}/financials`
      );
      return res.data;
    },
  });

  const { data: kanban } = useQuery({
    queryKey: ["project-kanban", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<KanbanBoard>>(
        `/projects/${id}/tasks/kanban`
      );
      return res.data;
    },
    enabled: tab === "tasks",
  });

  const advanceMutation = useMutation({
    mutationFn: () => api.post(`/projects/${id}/advance-stage`, { comments: "Stage advanced" }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["project", id] });
      toast.success("Stage advanced");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not advance stage")),
  });

  const reserveBomMutation = useMutation({
    mutationFn: (bomId: number) => api.post(`/projects/${id}/boms/${bomId}/reserve`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["project", id] });
      toast.success("Stock reserved from BOM");
    },
  });

  if (isLoading || !project) {
    return <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">Loading project…</div>;
  }

  const stageCount = project.stage_template === "execution" ? 11 : 15;
  const progressPct = dashboardSummary?.overall_progress_percent
    ?? Math.round((project.stage_number / stageCount) * 100);
  const bom = project.boms?.[0];

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title={project.name} description={`${project.project_code} · ${project.customer?.name ?? "Customer"}`}>
        <div className="flex flex-wrap gap-2">
          <Badge variant="outline" className="capitalize">{project.status}</Badge>
          <Badge className="bg-emerald-600 capitalize">{project.current_stage.replace(/_/g, " ")}</Badge>
          {project.status === "active" && (
            <PermissionGate action={ACTION_PERMISSIONS.project.advanceStage}>
              <Button className="bg-emerald-600 hover:bg-emerald-500" onClick={() => advanceMutation.mutate()}>
                Advance stage <ArrowRight className="ml-2 h-4 w-4" />
              </Button>
            </PermissionGate>
          )}
        </div>
      </PageHeader>

      <Card>
        <CardContent className="space-y-2 pt-6">
          <div className="flex justify-between text-sm">
            <span>Lifecycle progress (stage {project.stage_number}/{stageCount})</span>
            <span className="font-medium">{progressPct}%</span>
          </div>
          <div className="h-2 overflow-hidden rounded-full bg-muted">
            <div className="h-full bg-emerald-600 transition-all" style={{ width: `${progressPct}%` }} />
          </div>
        </CardContent>
      </Card>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-sm">
        <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Installation</CardTitle></CardHeader><CardContent>{project.installation_progress ?? 0}%</CardContent></Card>
        <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Testing</CardTitle></CardHeader><CardContent>{project.testing_progress ?? 0}%</CardContent></Card>
        <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Procurement</CardTitle></CardHeader><CardContent className="capitalize">{project.procurement_status ?? "—"}</CardContent></Card>
        <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Contract</CardTitle></CardHeader><CardContent className="font-semibold tabular-nums">{formatBdt(project.contract_value)}</CardContent></Card>
      </div>

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList className="flex flex-wrap h-auto">
          <TabsTrigger value="overview">Overview</TabsTrigger>
          <TabsTrigger value="stages">Stages</TabsTrigger>
          <TabsTrigger value="tasks">Tasks / Kanban</TabsTrigger>
          <TabsTrigger value="bom">BOM</TabsTrigger>
          <TabsTrigger value="dispatch">Dispatch</TabsTrigger>
          <TabsTrigger value="financials">Financials</TabsTrigger>
          <TabsTrigger value="net-metering">Net metering</TabsTrigger>
          <TabsTrigger value="site">Site reports</TabsTrigger>
        </TabsList>

        <TabsContent value="overview" className="space-y-4">
          {dashboardSummary && (
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-sm">
              <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Pending tasks</CardTitle></CardHeader><CardContent>{dashboardSummary.pending_tasks_count}</CardContent></Card>
              <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Overdue tasks</CardTitle></CardHeader><CardContent className={dashboardSummary.overdue_tasks_count ? "text-red-600 font-semibold" : ""}>{dashboardSummary.overdue_tasks_count}</CardContent></Card>
              <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">BOM status</CardTitle></CardHeader><CardContent className="capitalize">{dashboardSummary.bom_status ?? "—"}</CardContent></Card>
              <Card><CardHeader className="pb-1"><CardTitle className="text-xs text-muted-foreground">Current stage</CardTitle></CardHeader><CardContent className="capitalize">{dashboardSummary.current_stage?.name ?? project.current_stage.replace(/_/g, " ")}</CardContent></Card>
            </div>
          )}
          <div className="grid gap-4 md:grid-cols-2">
            <Card>
              <CardHeader><CardTitle className="text-base">Site & technical</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p><span className="text-muted-foreground">Address:</span> {project.site_address ?? "—"}</p>
                <p><span className="text-muted-foreground">District:</span> {project.district ?? "—"}</p>
                <p><span className="text-muted-foreground">Capacity:</span> {project.capacity_kw ? `${project.capacity_kw} kW` : "—"}</p>
                <p><span className="text-muted-foreground">Target completion:</span> {project.target_completion_date ? formatDate(project.target_completion_date) : "—"}</p>
                {project.engineering_notes && <p className="italic text-muted-foreground">{project.engineering_notes}</p>}
              </CardContent>
            </Card>
            <Card>
              <CardHeader><CardTitle className="text-base">Linked modules</CardTitle></CardHeader>
              <CardContent className="flex flex-col gap-2 text-sm">
                {project.quotation_id && (
                  <Link href={`/sales/quotations/${project.quotation_id}`} className="text-emerald-600 hover:underline">
                    View quotation
                  </Link>
                )}
                <Link href={`/projects/${id}/documents`} className="text-emerald-600 hover:underline">
                  Document center
                </Link>
                <Link href={`/sales/invoices?project_id=${id}`} className="text-emerald-600 hover:underline">
                  Project invoices
                </Link>
                <Link href={`/procurement/purchase-orders?project_id=${id}`} className="text-emerald-600 hover:underline">Project POs</Link>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <TabsContent value="stages" className="space-y-4">
          {project.stages && <ProjectStageWorkflowPanel projectId={id} stages={project.stages} />}
          {project.stages && <ProjectStageTimeline stages={project.stages} />}
        </TabsContent>

        <TabsContent value="tasks">
          {kanban ? <ProjectKanbanBoard board={kanban} /> : <p className="text-sm text-muted-foreground">Loading tasks…</p>}
        </TabsContent>

        <TabsContent value="bom" className="space-y-4">
          <ProjectBomManager projectId={id} boms={project.boms ?? []} />
          {bom && bom.status === "approved" && (
            <PermissionGate action={ACTION_PERMISSIONS.project.bomReserve}>
              <Button variant="outline" onClick={() => reserveBomMutation.mutate(bom.id)}>
                <Package className="mr-2 h-4 w-4" /> Reserve inventory
              </Button>
            </PermissionGate>
          )}
        </TabsContent>

        <TabsContent value="dispatch">
          {project.material_dispatches?.length ? (
            <ul className="space-y-2">
              {project.material_dispatches.map((d) => (
                <li key={d.id} className="flex justify-between rounded-md border px-4 py-3 text-sm">
                  <span className="font-mono">{d.dispatch_number}</span>
                  <span className="capitalize">{d.status}</span>
                  <span>{formatDate(d.dispatch_date)}</span>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-muted-foreground">No material dispatches yet.</p>
          )}
        </TabsContent>

        <TabsContent value="financials" className="space-y-4">
          <ProjectFinancialWidgets financials={financials} />
          {canViewProfitability && dashboardSummary?.profitability && (
            <ProjectProfitabilityPanel data={dashboardSummary.profitability} />
          )}
        </TabsContent>

        <TabsContent value="net-metering">
          <NetMeteringTrackerPanel tracker={project.net_metering_tracker} />
        </TabsContent>

        <TabsContent value="site">
          {project.site_reports?.length ? (
            <ul className="space-y-2">
              {project.site_reports.map((r) => (
                <li key={r.id} className="rounded-md border px-4 py-3 text-sm">
                  <div className="flex justify-between">
                    <span className="capitalize">{r.report_type.replace(/_/g, " ")}</span>
                    <span>{formatDate(r.report_date)}</span>
                  </div>
                  {r.progress_percent != null && <p className="text-muted-foreground">Progress: {r.progress_percent}%</p>}
                  {r.notes && <p className="mt-1">{r.notes}</p>}
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-muted-foreground">No site reports logged.</p>
          )}
        </TabsContent>
      </Tabs>
    </div>
  );
}
