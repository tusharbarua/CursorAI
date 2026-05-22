"use client";

import { useQuery } from "@tanstack/react-query";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";

interface RoleRow {
  id: number;
  name: string;
  description: string;
  has_financial_access: boolean;
  permissions_count: number;
  permissions: string[];
}

export default function RolesSettingsPage() {
  const { data, isLoading } = useQuery({
    queryKey: ["roles"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<RoleRow[]>>("/core/roles");
      return res.data;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Roles & permissions"
        description="Super Admin, Director, Accounts, Sales, Procurement, Store Manager, Engineer, HR, Viewer"
      />
      {isLoading && <p className="text-muted-foreground">Loading roles…</p>}
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {data?.map((role) => (
          <Card key={role.id}>
            <CardHeader>
              <CardTitle className="capitalize text-lg">{role.name.replace(/-/g, " ")}</CardTitle>
              <p className="text-sm text-muted-foreground">{role.description}</p>
            </CardHeader>
            <CardContent className="space-y-2">
              {role.has_financial_access && (
                <Badge className="bg-emerald-600">Financial access</Badge>
              )}
              <p className="text-sm text-muted-foreground">
                {role.permissions_count} permissions
              </p>
            </CardContent>
          </Card>
        ))}
      </div>
    </div>
  );
}
