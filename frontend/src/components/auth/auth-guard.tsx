"use client";

import { useEffect } from "react";
import { useRouter } from "next/navigation";
import { useAuthBootstrap } from "@/hooks/use-auth-bootstrap";
import { useAuthStore } from "@/stores/auth-store";
import { Skeleton } from "@/components/ui/skeleton";

export function AuthGuard({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const { isLoading, isError } = useAuthBootstrap();

  useEffect(() => {
    if (!isLoading && (isError || !isAuthenticated)) {
      const token =
        typeof window !== "undefined"
          ? localStorage.getItem("alektra_auth_token")
          : null;
      if (!token) {
        router.replace("/login");
      }
    }
  }, [isLoading, isError, isAuthenticated, router]);

  if (isLoading) {
    return (
      <div className="flex flex-1 flex-col gap-4 p-6">
        <Skeleton className="h-8 w-64" />
        <div className="grid gap-4 md:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <Skeleton key={i} className="h-28" />
          ))}
        </div>
      </div>
    );
  }

  return <>{children}</>;
}
