"use client";

import { useEffect, useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { toast } from "sonner";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import type { ApiSuccessResponse } from "@/types/api";

interface RoleRow {
  id: number;
  name: string;
  description: string;
  has_financial_access: boolean;
  permissions_count: number;
  permissions: string[];
}

interface PermissionRow {
  id: number;
  name: string;
  module: string;
}

interface PermissionMatrixResponse {
  modules: Record<string, PermissionRow[]>;
  roles: Array<{
    name: string;
    permissions: string[];
  }>;
}

export default function RolesSettingsPage() {
  const queryClient = useQueryClient();
  const [selectedRoleName, setSelectedRoleName] = useState<string>("");
  const [workingPermissions, setWorkingPermissions] = useState<Set<string>>(new Set());

  const { data: roles, isLoading } = useQuery({
    queryKey: ["roles"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<RoleRow[]>>("/core/roles");
      return res.data;
    },
  });

  const { data: matrix, isLoading: matrixLoading } = useQuery({
    queryKey: ["roles-permission-matrix"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<PermissionMatrixResponse>>("/core/roles/permission-matrix");
      return data.data;
    },
  });

  const selectedRole = useMemo(() => {
    if (!roles?.length) return undefined;
    return roles.find((role) => role.name === selectedRoleName) ?? roles[0];
  }, [roles, selectedRoleName]);

  const selectedRolePermissions = useMemo(() => {
    if (!selectedRole) return [];
    return matrix?.roles.find((role) => role.name === selectedRole.name)?.permissions ?? selectedRole.permissions ?? [];
  }, [matrix?.roles, selectedRole]);

  useEffect(() => {
    setWorkingPermissions(new Set(selectedRolePermissions));
  }, [selectedRolePermissions]);

  const groupedModules = useMemo(() => {
    if (!matrix?.modules) return [];
    return Object.entries(matrix.modules).sort(([a], [b]) => a.localeCompare(b));
  }, [matrix?.modules]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (!selectedRole) return;
      await api.put(`/core/roles/${selectedRole.id}/permissions`, {
        permissions: Array.from(workingPermissions),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["roles"] });
      await queryClient.invalidateQueries({ queryKey: ["roles-permission-matrix"] });
      toast.success("Role permissions updated");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to update role permissions")),
  });

  const togglePermission = (name: string, checked: boolean) => {
    setWorkingPermissions((prev) => {
      const next = new Set(prev);
      if (checked) next.add(name);
      else next.delete(name);
      return next;
    });
  };

  const setModulePermissions = (modulePermissions: PermissionRow[], checked: boolean) => {
    setWorkingPermissions((prev) => {
      const next = new Set(prev);
      for (const permission of modulePermissions) {
        if (checked) next.add(permission.name);
        else next.delete(permission.name);
      }
      return next;
    });
  };

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Roles & permissions"
        description="Super Admin, Director, Accounts, Sales, Procurement, Store Manager, Engineer, HR, Viewer"
      />
      {(isLoading || matrixLoading) && <p className="text-muted-foreground">Loading roles…</p>}

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {roles?.map((role) => (
          <button
            key={role.id}
            type="button"
            onClick={() => setSelectedRoleName(role.name)}
            className="text-left"
          >
            <Card className={selectedRole?.id === role.id ? "border-emerald-500" : ""}>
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
          </button>
        ))}
      </div>

      {selectedRole && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle className="capitalize">{selectedRole.name.replace(/-/g, " ")} permissions</CardTitle>
            <Button
              className="bg-emerald-600 hover:bg-emerald-500"
              onClick={() => saveMutation.mutate()}
              disabled={saveMutation.isPending}
            >
              {saveMutation.isPending ? "Saving…" : "Save changes"}
            </Button>
          </CardHeader>
          <CardContent className="space-y-4">
            {groupedModules.map(([module, modulePermissions]) => {
              const selectedCount = modulePermissions.filter((p) => workingPermissions.has(p.name)).length;
              const allSelected = modulePermissions.length > 0 && selectedCount === modulePermissions.length;
              return (
                <div key={module} className="rounded-lg border p-4">
                  <div className="mb-3 flex items-center justify-between gap-3">
                    <div>
                      <p className="font-medium capitalize">{module.replace(/-/g, " ")}</p>
                      <p className="text-xs text-muted-foreground">{selectedCount}/{modulePermissions.length} selected</p>
                    </div>
                    <div className="flex gap-2">
                      <Button variant="outline" size="sm" onClick={() => setModulePermissions(modulePermissions, true)}>Select all</Button>
                      <Button variant="outline" size="sm" onClick={() => setModulePermissions(modulePermissions, false)}>Clear</Button>
                    </div>
                  </div>
                  <div className="grid gap-2 md:grid-cols-2">
                    {modulePermissions.map((permission) => (
                      <label key={permission.id} className="flex items-center gap-2 rounded border px-2 py-1 text-sm">
                        <Checkbox
                          checked={workingPermissions.has(permission.name)}
                          onCheckedChange={(checked) => togglePermission(permission.name, checked === true)}
                        />
                        <span>{permission.name}</span>
                      </label>
                    ))}
                  </div>
                </div>
              );
            })}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
