"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { PermissionGate } from "@/components/auth/permission-gate";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { getApiErrorMessage } from "@/lib/api-error";
import { formatDate } from "@/lib/format";
import { useCanApproveProjectStage } from "@/lib/project-workflow-access";
import type { ProjectStage } from "@/types/projects";

const STATUS_LABELS: Record<string, string> = {
  pending: "Pending",
  in_progress: "In Progress",
  submitted_for_approval: "Submitted for Approval",
  approved: "Approved / Done",
  rejected: "Rejected / Rework",
  blocked: "Blocked",
  completed: "Completed",
};

function isOverdue(stage: ProjectStage) {
  return (
    stage.target_date &&
    !["approved", "completed"].includes(stage.status) &&
    new Date(stage.target_date) < new Date()
  );
}

function isActiveStage(stage: ProjectStage, stages: ProjectStage[]) {
  const current = stages.find((s) => ["pending", "in_progress", "submitted_for_approval", "rejected"].includes(s.status));
  return current?.id === stage.id;
}

export function ProjectStageWorkflowPanel({
  projectId,
  stages,
}: {
  projectId: number;
  stages: ProjectStage[];
}) {
  const queryClient = useQueryClient();
  const canApprove = useCanApproveProjectStage();

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ["project", projectId] });
  };

  const startMutation = useMutation({
    mutationFn: (stageId: number) =>
      api.patch(`/projects/${projectId}/stages/${stageId}`, { status: "in_progress" }),
    onSuccess: () => {
      invalidate();
      toast.success("Stage started");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not start stage")),
  });

  const submitMutation = useMutation({
    mutationFn: (stageId: number) => api.post(`/projects/${projectId}/stages/${stageId}/submit`),
    onSuccess: () => {
      invalidate();
      toast.success("Stage submitted for approval");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not submit stage")),
  });

  const approveMutation = useMutation({
    mutationFn: (stageId: number) => api.post(`/projects/${projectId}/stages/${stageId}/approve`),
    onSuccess: () => {
      invalidate();
      toast.success("Stage approved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not approve stage")),
  });

  const completeMutation = useMutation({
    mutationFn: (stageId: number) => api.post(`/projects/${projectId}/stages/${stageId}/complete`),
    onSuccess: () => {
      invalidate();
      toast.success("Stage completed");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not complete stage")),
  });

  return (
    <div className="space-y-3">
      {stages.map((stage) => {
        const active = isActiveStage(stage, stages);
        const openTasks = (stage.tasks ?? []).filter(
          (t) => !["completed", "done", "cancelled"].includes(t.status)
        );

        return (
          <Card key={stage.id} className={isOverdue(stage) ? "border-amber-500/50" : undefined}>
            <CardHeader className="flex flex-row items-start justify-between gap-3 pb-2">
              <div>
                <CardTitle className="text-base">
                  {stage.stage_number}. {stage.stage_name}
                </CardTitle>
                <div className="mt-1 flex flex-wrap gap-2 text-xs text-muted-foreground">
                  {stage.target_date && <span>Target: {formatDate(stage.target_date)}</span>}
                  {stage.assignments?.length ? (
                    <span>
                      Assigned: {stage.assignments.map((a) => a.user?.name ?? a.user_id).join(", ")}
                    </span>
                  ) : null}
                  {openTasks.length > 0 && (
                    <span>Open tasks: {openTasks.map((t) => t.title).join(", ")}</span>
                  )}
                </div>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                {active && <Badge className="bg-emerald-600">Current</Badge>}
                {isOverdue(stage) && <Badge variant="destructive">Overdue</Badge>}
                <Badge variant="outline">{STATUS_LABELS[stage.status] ?? stage.status}</Badge>
              </div>
            </CardHeader>
            <CardContent className="flex flex-wrap gap-2">
              {active && stage.status === "pending" && (
                <Button
                  size="sm"
                  variant="outline"
                  disabled={startMutation.isPending}
                  onClick={() => startMutation.mutate(stage.id)}
                >
                  Start stage
                </Button>
              )}
              {active && stage.status === "in_progress" && (
                <>
                  <Button
                    size="sm"
                    variant="outline"
                    disabled={submitMutation.isPending}
                    onClick={() => submitMutation.mutate(stage.id)}
                  >
                    Submit for approval
                  </Button>
                  {canApprove && (
                    <Button
                      size="sm"
                      className="bg-emerald-600 hover:bg-emerald-500"
                      disabled={completeMutation.isPending}
                      onClick={() => completeMutation.mutate(stage.id)}
                    >
                      Complete stage
                    </Button>
                  )}
                </>
              )}
              {active && stage.status === "rejected" && (
                <Button
                  size="sm"
                  variant="outline"
                  disabled={startMutation.isPending}
                  onClick={() => startMutation.mutate(stage.id)}
                >
                  Resume stage
                </Button>
              )}
              {active && stage.status === "submitted_for_approval" && (
                <PermissionGate action={ACTION_PERMISSIONS.project.approveStage}>
                  <Button
                    size="sm"
                    className="bg-emerald-600 hover:bg-emerald-500"
                    disabled={approveMutation.isPending}
                    onClick={() => approveMutation.mutate(stage.id)}
                  >
                    Approve stage
                  </Button>
                </PermissionGate>
              )}
              {stage.tasks?.length ? (
                <span className="self-center text-xs text-muted-foreground">
                  {stage.tasks.filter((t) => t.status === "completed" || t.status === "done").length}/
                  {stage.tasks.length} tasks done
                </span>
              ) : null}
            </CardContent>
          </Card>
        );
      })}
    </div>
  );
}
