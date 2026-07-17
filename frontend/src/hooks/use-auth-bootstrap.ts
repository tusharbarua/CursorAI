"use client";

import { useEffect } from "react";
import { useQuery } from "@tanstack/react-query";
import { api } from "@/lib/api";
import { endAuthenticatedSession, readAuthToken } from "@/lib/auth-session";
import { useAuthStore } from "@/stores/auth-store";
import type { ApiResponse, User } from "@/types/api";

export function useAuthBootstrap() {
  const setUser = useAuthStore((s) => s.setUser);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const currentUserId = useAuthStore((s) => s.user?.id ?? null);

  const hasToken = typeof window !== "undefined" && !!readAuthToken();

  const query = useQuery({
    queryKey: ["auth", "me", currentUserId ?? "anonymous"],
    queryFn: async () => {
      const { data } = await api.get<ApiResponse<User>>("/auth/me");
      return data.data;
    },
    enabled: hasToken || isAuthenticated,
    retry: false,
    staleTime: 30 * 1000,
  });

  useEffect(() => {
    if (!query.data) {
      return;
    }
    // Never clobber a newer login with a stale /me payload for a different user.
    if (currentUserId != null && query.data.id !== currentUserId) {
      return;
    }
    setUser(query.data);
  }, [query.data, setUser, currentUserId]);

  useEffect(() => {
    if (query.isError) {
      endAuthenticatedSession();
    }
  }, [query.isError]);

  return {
    isLoading: (hasToken || isAuthenticated) && query.isLoading,
    isError: query.isError,
    user: query.data,
  };
}
