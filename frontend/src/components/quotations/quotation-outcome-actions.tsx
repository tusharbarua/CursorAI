"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { Archive, Clock, Trophy, XCircle } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import {
  quotationSupportsOutcomeActions,
  userCanArchiveQuotation,
  userCanSetQuotationOutcome,
} from "@/lib/quotation-outcome-access";
import { useAuthStore } from "@/stores/auth-store";
import type { Quotation, QuotationOutcomeStatus } from "@/types/quotations";

const OUTCOME_LABELS: Record<QuotationOutcomeStatus, string> = {
  pending_decision: "Pending Decision",
  unsold: "Unsold",
  sold: "Sold",
  archived: "Archived",
};

export function QuotationOutcomeBadge({ outcome }: { outcome?: QuotationOutcomeStatus | null }) {
  if (!outcome) return null;

  const variant =
    outcome === "sold"
      ? "default"
      : outcome === "unsold"
        ? "destructive"
        : outcome === "archived"
          ? "secondary"
          : "outline";

  return (
    <Badge variant={variant} className="capitalize">
      {OUTCOME_LABELS[outcome]}
    </Badge>
  );
}

export function QuotationOutcomeActions({
  quotationId,
  quotation,
  onUpdated,
}: {
  quotationId: number;
  quotation: Quotation;
  onUpdated?: () => void;
}) {
  const queryClient = useQueryClient();
  const user = useAuthStore((s) => s.user);
  const canSetOutcome = userCanSetQuotationOutcome(user);
  const canArchive = userCanArchiveQuotation(user);

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ["quotation", quotationId] });
    queryClient.invalidateQueries({ queryKey: ["quotations"] });
    onUpdated?.();
  };

  const mutation = useMutation({
    mutationFn: async (action: "pending-decision" | "unsold" | "sold" | "archive") => {
      const { data: res } = await api.post(`/sales/quotations/${quotationId}/outcome/${action}`);
      return res.data;
    },
    onSuccess: (data, action) => {
      invalidate();
      if (action === "sold") {
        const projectId = data?.project?.id ?? quotation.converted_project_id;
        toast.success(
          data?.created === false
            ? "Quotation already linked to project"
            : "Quotation marked sold — project created"
        );
        if (projectId) {
          window.location.href = `/projects/${projectId}`;
        }
        return;
      }
      toast.success("Quotation outcome updated");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Could not update quotation outcome")),
  });

  const disabled = mutation.isPending;
  const hasProject = Boolean(quotation.converted_project_id);
  const statusAllowsActions =
    quotationSupportsOutcomeActions(quotation.status) || hasProject;
  const soldLocked = quotation.outcome_status === "sold" || hasProject;

  return (
    <Card className="border-emerald-500/20 bg-emerald-500/5">
      <CardHeader className="pb-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Sales outcome</CardTitle>
          <QuotationOutcomeBadge outcome={quotation.outcome_status} />
        </div>
      </CardHeader>
      <CardContent className="space-y-3">
        {!canSetOutcome && (
          <p className="text-sm text-muted-foreground">
            Only Super Admin, Director, or Sales can update quotation outcomes.
          </p>
        )}

        {canSetOutcome && !statusAllowsActions && (
          <p className="text-sm text-amber-800">
            Mark the quotation as <strong>Sent</strong> or get it <strong>Approved</strong> first,
            then use Sold / Pending Decision / Unsold here.
          </p>
        )}

        {hasProject && quotation.converted_project_id && (
          <Button variant="outline" size="sm" asChild>
            <Link href={`/projects/${quotation.converted_project_id}`}>View linked project</Link>
          </Button>
        )}

        {canSetOutcome && statusAllowsActions && !soldLocked && (
          <div className="flex flex-wrap gap-2">
            <Button
              size="sm"
              className="bg-emerald-600 hover:bg-emerald-500"
              disabled={disabled}
              onClick={() => mutation.mutate("sold")}
            >
              <Trophy className="mr-2 h-4 w-4" />
              Sold
            </Button>
            <Button
              size="sm"
              variant="outline"
              disabled={disabled || quotation.outcome_status === "pending_decision"}
              onClick={() => mutation.mutate("pending-decision")}
            >
              <Clock className="mr-2 h-4 w-4" />
              Pending Decision
            </Button>
            <Button
              size="sm"
              variant="outline"
              disabled={disabled || quotation.outcome_status === "unsold"}
              onClick={() => mutation.mutate("unsold")}
            >
              <XCircle className="mr-2 h-4 w-4" />
              Unsold
            </Button>
            {canArchive && quotation.outcome_status !== "archived" && (
              <Button
                size="sm"
                variant="secondary"
                disabled={disabled}
                onClick={() => mutation.mutate("archive")}
              >
                <Archive className="mr-2 h-4 w-4" />
                Archive
              </Button>
            )}
          </div>
        )}

        {soldLocked && quotation.outcome_status === "sold" && (
          <p className="text-sm text-muted-foreground">
            This quotation is sold and linked to project execution.
          </p>
        )}
      </CardContent>
    </Card>
  );
}
