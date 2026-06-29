"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Trash2 } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { PermissionGate } from "@/components/auth/permission-gate";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import type { PaginatedResponse } from "@/types/api";
import type { Employee } from "@/types/hr";

export default function EmployeesPage() {
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ["hr-employees", search, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Employee>>("/hr/employees", {
        params: { search: search || undefined, page, per_page: 25 },
      });
      return res;
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/hr/employees/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["hr-employees"] });
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Employees" description="Employee directory and profiles">
        <PermissionGate action={ACTION_PERMISSIONS.employee.create}>
          <Button asChild className="bg-emerald-600 hover:bg-emerald-500">
            <Link href="/hr/employees/new">
              <Plus className="mr-2 h-4 w-4" />
              New employee
            </Link>
          </Button>
        </PermissionGate>
      </PageHeader>

      <SearchInput
        value={search}
        onChange={(v) => {
          setSearch(v);
          setPage(1);
        }}
        placeholder="Search name, code, email, phone…"
      />

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Name</TableHead>
              <TableHead>Photo</TableHead>
              <TableHead>Department</TableHead>
              <TableHead>Designation</TableHead>
              <TableHead>Phone</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  Loading employees…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  No employees found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((employee) => (
              <TableRow key={employee.id} className="hover:bg-muted/50">
                <TableCell className="font-mono text-sm">
                  <Link
                    href={`/hr/employees/${employee.id}`}
                    className="text-emerald-700 hover:underline dark:text-emerald-400"
                  >
                    {employee.employee_code}
                  </Link>
                </TableCell>
                <TableCell className="font-medium">
                  <Link href={`/hr/employees/${employee.id}`}>
                    {employee.full_name ?? `${employee.first_name} ${employee.last_name ?? ""}`.trim()}
                  </Link>
                </TableCell>
                <TableCell>
                  {employee.photo_url ? (
                    <img src={employee.photo_url} alt={employee.full_name ?? employee.first_name} className="h-10 w-10 rounded-full object-cover" />
                  ) : (
                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-muted text-xs">N/A</div>
                  )}
                </TableCell>
                <TableCell>{employee.department?.name ?? "—"}</TableCell>
                <TableCell>{employee.designation?.name ?? "—"}</TableCell>
                <TableCell>{employee.phone ?? "—"}</TableCell>
                <TableCell>
                  <StatusBadge status={employee.employment_status ?? (employee.is_active ? "active" : "inactive")} />
                </TableCell>
                <TableCell>
                  <div className="flex justify-end gap-2">
                    <PermissionGate action={ACTION_PERMISSIONS.employee.update}>
                      <Button size="sm" variant="outline" asChild>
                        <Link href={`/hr/employees/${employee.id}/edit`}>
                          <Pencil className="h-3 w-3" />
                        </Link>
                      </Button>
                    </PermissionGate>
                    <PermissionGate action={ACTION_PERMISSIONS.employee.delete}>
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={deleteMutation.isPending}
                        onClick={() => {
                          const confirmed = window.confirm(
                            "Delete Employee\n\nThis employee record will be archived, not permanently removed.\n\nDo you want to continue?"
                          );
                          if (confirmed) deleteMutation.mutate(employee.id);
                        }}
                      >
                        <Trash2 className="h-3 w-3" />
                      </Button>
                    </PermissionGate>
                  </div>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>
    </div>
  );
}
