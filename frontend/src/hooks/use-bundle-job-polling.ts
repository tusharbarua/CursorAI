"use client";

import { useQuery } from "@tanstack/react-query";
import { fetchBundleJobStatus } from "@/lib/documents-api";
import type { BundleJobStatus } from "@/types/documents";

const POLL_INTERVAL_MS = 3000;
const TIMEOUT_MS = 5 * 60 * 1000;

export function useBundleJobPolling(projectId: number, jobToken: string | null) {
  const startedAt = jobToken ? Date.now() : null;

  return useQuery<BundleJobStatus>({
    queryKey: ["bundle-job", projectId, jobToken],
    queryFn: () => fetchBundleJobStatus(projectId, jobToken!),
    enabled: Boolean(projectId && jobToken),
    refetchInterval: (query) => {
      const status = query.state.data?.status;
      if (!status || status === "completed" || status === "failed") {
        return false;
      }

      if (startedAt && Date.now() - startedAt > TIMEOUT_MS) {
        return false;
      }

      return POLL_INTERVAL_MS;
    },
    retry: 2,
  });
}

export function isBundleJobTimedOut(
  jobToken: string | null,
  startedAt: number | null,
  status?: BundleJobStatus["status"]
): boolean {
  if (!jobToken || !startedAt || status === "completed" || status === "failed") {
    return false;
  }
  return Date.now() - startedAt > TIMEOUT_MS;
}
