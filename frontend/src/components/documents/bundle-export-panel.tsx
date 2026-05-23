"use client";

import { useEffect, useState } from "react";
import { AlertCircle, CheckCircle2, Download, Loader2, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useCanPerformAction } from "@/hooks/use-can-action";
import { isBundleJobTimedOut, useBundleJobPolling } from "@/hooks/use-bundle-job-polling";
import {
  downloadDocumentBundle,
  generateDocumentBundle,
} from "@/lib/documents-api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { BUNDLE_TYPES, type BundleType } from "@/types/documents";

export function BundleExportPanel({ projectId }: { projectId: number }) {
  const [bundleType, setBundleType] = useState<BundleType>("handover");
  const [jobToken, setJobToken] = useState<string | null>(null);
  const [startedAt, setStartedAt] = useState<number | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [downloading, setDownloading] = useState(false);
  const canGenerateBundle = useCanPerformAction(ACTION_PERMISSIONS.document.bundle);
  const canDownloadBundle = useCanPerformAction(ACTION_PERMISSIONS.document.bundleDownload);

  const { data: job, isFetching, refetch, isError } = useBundleJobPolling(projectId, jobToken);
  const timedOut = isBundleJobTimedOut(jobToken, startedAt, job?.status);

  useEffect(() => {
    if (job?.status === "completed") {
      toast.success("Document bundle is ready to download.");
    }
    if (job?.status === "failed") {
      toast.error(job.error ?? "Bundle generation failed.");
    }
  }, [job?.status, job?.error]);

  const startGeneration = async () => {
    if (!canGenerateBundle) return;
    setSubmitting(true);
    try {
      const result = await generateDocumentBundle(projectId, bundleType, true);
      setJobToken(result.job_token);
      setStartedAt(Date.now());
      toast.info("Bundle queued for background processing.");
    } catch {
      toast.error("Failed to queue bundle generation.");
    } finally {
      setSubmitting(false);
    }
  };

  const handleDownload = async () => {
    if (!canDownloadBundle || !job?.token || !job.filename) return;
    setDownloading(true);
    try {
      await downloadDocumentBundle(projectId, job.token, job.filename);
      toast.success("Bundle download started.");
    } catch {
      toast.error("Failed to download bundle.");
    } finally {
      setDownloading(false);
    }
  };

  const resetJob = () => {
    setJobToken(null);
    setStartedAt(null);
  };

  const showProgress = Boolean(jobToken && job?.status !== "completed" && job?.status !== "failed" && !timedOut);

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Export document bundle</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <Select
          value={bundleType}
          onValueChange={(v) => setBundleType(v as BundleType)}
          disabled={!canGenerateBundle}
        >
          <SelectTrigger>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {BUNDLE_TYPES.map((b) => (
              <SelectItem key={b.value} value={b.value}>
                {b.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>

        <PermissionGate action={ACTION_PERMISSIONS.document.bundle}>
          <Button
            className="w-full bg-emerald-600 hover:bg-emerald-500"
            disabled={submitting || showProgress}
            onClick={() => void startGeneration()}
          >
            {submitting ? (
              <>
                <Loader2 className="mr-2 size-4 animate-spin" />
                Queueing…
              </>
            ) : (
              "Generate ZIP package"
            )}
          </Button>
        </PermissionGate>

        {showProgress && (
          <div className="space-y-2 rounded-lg border bg-muted/30 p-4">
            <div className="flex items-center gap-2 text-sm font-medium">
              <Loader2 className="size-4 animate-spin text-emerald-600" />
              Building bundle in queue…
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-muted">
              <div
                className="h-full bg-emerald-600 transition-all duration-500"
                style={{ width: `${job?.status === "queued" ? 35 : 70}%` }}
              />
            </div>
            <p className="text-xs text-muted-foreground">
              {isFetching ? "Checking job status…" : "Processing documents and manifest PDF."}
            </p>
          </div>
        )}

        {job?.status === "completed" && job.token && (
          <div className="space-y-3 rounded-lg border border-emerald-200 bg-emerald-50/50 p-4">
            <div className="flex items-center gap-2 text-sm font-medium text-emerald-800">
              <CheckCircle2 className="size-4" />
              Bundle ready ({job.document_count ?? 0} documents)
            </div>
            <PermissionGate action={ACTION_PERMISSIONS.document.bundleDownload}>
              <Button className="w-full" disabled={downloading} onClick={() => void handleDownload()}>
                <Download className="mr-2 size-4" />
                {downloading ? "Downloading…" : "Download bundle"}
              </Button>
            </PermissionGate>
            <PermissionGate action={ACTION_PERMISSIONS.document.bundle}>
              <Button variant="ghost" size="sm" className="w-full" onClick={resetJob}>
                Generate another bundle
              </Button>
            </PermissionGate>
          </div>
        )}

        {(job?.status === "failed" || timedOut || isError) && (
          <div className="space-y-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
            <div className="flex items-center gap-2 text-sm font-medium text-destructive">
              <AlertCircle className="size-4" />
              {timedOut ? "Bundle generation timed out." : job?.error ?? "Bundle generation failed."}
            </div>
            <div className="flex gap-2">
              <Button variant="outline" size="sm" onClick={() => void refetch()}>
                <RefreshCw className="mr-1 size-4" />
                Retry status
              </Button>
              <PermissionGate action={ACTION_PERMISSIONS.document.bundle}>
                <Button variant="outline" size="sm" onClick={() => void startGeneration()}>
                  Retry generation
                </Button>
              </PermissionGate>
            </div>
          </div>
        )}

        <p className="text-xs text-muted-foreground">
          Bundles are generated asynchronously and include categorized files plus a manifest PDF.
        </p>
      </CardContent>
    </Card>
  );
}
