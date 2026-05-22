"use client";

import { useQuery } from "@tanstack/react-query";
import { api } from "@/lib/api";
import type { DashboardOverview } from "@/types/api";

export function useDashboard() {
  return useQuery({
    queryKey: ["dashboard", "overview"],
    queryFn: async () => {
      const { data } = await api.get<{ data: DashboardOverview }>(
        "/dashboard/overview"
      );
      return data.data;
    },
    staleTime: 60_000,
  });
}
