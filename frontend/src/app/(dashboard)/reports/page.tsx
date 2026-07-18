"use client";

import Link from "next/link";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { reportCards } from "@/lib/reports-navigation";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/stores/auth-store";

export default function ReportsPage() {
  const user = useAuthStore((s) => s.user);
  const isSuperAdmin = Boolean(user?.roles?.includes("super-admin"));
  const permissions = user?.permissions ?? [];

  const visibleCards = reportCards.filter(
    (card) => isSuperAdmin || permissions.includes(card.permission)
  );

  return (
    <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
      <PageHeader
        title="Reports"
        description="Cross-module analytics with PDF and Excel export."
      />

      {visibleCards.length === 0 ? (
        <p className="text-sm text-muted-foreground">
          You do not have permission to view any reports.
        </p>
      ) : (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {visibleCards.map((card) => {
            const content = (
              <Card
                className={cn(
                  "h-full transition-colors",
                  card.comingSoon
                    ? "opacity-70"
                    : "hover:border-primary/40 hover:bg-muted/30"
                )}
              >
                <CardHeader className="space-y-3">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-muted">
                      <card.icon className="h-5 w-5 text-foreground" />
                    </div>
                    {card.comingSoon && <Badge variant="secondary">Coming soon</Badge>}
                  </div>
                  <CardTitle className="text-base">{card.title}</CardTitle>
                  <CardDescription>{card.description}</CardDescription>
                </CardHeader>
              </Card>
            );

            if (card.comingSoon) {
              return (
                <div key={card.href} className="cursor-not-allowed" aria-disabled>
                  {content}
                </div>
              );
            }

            return (
              <Link key={card.href} href={card.href} className="block focus-visible:outline-none">
                {content}
              </Link>
            );
          })}
        </div>
      )}
    </div>
  );
}
