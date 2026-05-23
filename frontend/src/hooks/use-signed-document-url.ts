"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { fetchSignedDocumentUrl } from "@/lib/documents-api";
import { withRetry } from "@/lib/api-retry";
import type { SignedUrlResponse } from "@/types/documents";

const REFRESH_BUFFER_MS = 60_000;

export function useSignedDocumentUrl(
  projectId: number | null | undefined,
  documentId: number | null | undefined,
  mode: "preview" | "download",
  enabled = true
) {
  const [signed, setSigned] = useState<SignedUrlResponse | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const refreshTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const clearRefreshTimer = useCallback(() => {
    if (refreshTimer.current) {
      clearTimeout(refreshTimer.current);
      refreshTimer.current = null;
    }
  }, []);

  const scheduleRefresh = useCallback(
    (expiresAt: string, refreshFn: () => void) => {
      clearRefreshTimer();
      const delay = new Date(expiresAt).getTime() - Date.now() - REFRESH_BUFFER_MS;
      if (delay <= 0) {
        refreshFn();
        return;
      }
      refreshTimer.current = setTimeout(refreshFn, delay);
    },
    [clearRefreshTimer]
  );

  const refresh = useCallback(async () => {
    if (!enabled || !projectId || !documentId) {
      setSigned(null);
      return;
    }

    setLoading(true);
    setError(null);

    try {
      const data = await withRetry(() => fetchSignedDocumentUrl(projectId, documentId, mode));
      setSigned(data);
      scheduleRefresh(data.expires_at, () => {
        void refresh();
      });
    } catch {
      setSigned(null);
      setError("Unable to load secure document link. The link may have expired.");
    } finally {
      setLoading(false);
    }
  }, [documentId, enabled, mode, projectId, scheduleRefresh]);

  useEffect(() => {
    void refresh();
    return clearRefreshTimer;
  }, [refresh, clearRefreshTimer]);

  return {
    url: signed?.url ?? null,
    filename: signed?.filename ?? null,
    expiresAt: signed?.expires_at ?? null,
    loading,
    error,
    refresh,
  };
}
