"use client";

import { useQuery } from "@tanstack/react-query";
import { Plus } from "lucide-react";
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

  const { data, isLoading } = useQuery({
    queryKey: ["hr-employees", search, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Employee>>("/hr/employees", {
        params: { search: search || undefined, page, per_page: 25 },
      });
      return res;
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
              <TableHead>Department</TableHead>
              <TableHead>Designation</TableHead>
              <TableHead>Phone</TableHead>
              <TableHead>Status</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Loading employees…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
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
                <TableCell>{employee.department?.name ?? "—"}</TableCell>
                <TableCell>{employee.designation?.name ?? "—"}</TableCell>
                <TableCell>{employee.phone ?? "—"}</TableCell>
                <TableCell>
                  <StatusBadge status={employee.employment_status ?? (employee.is_active ? "active" : "inactive")} />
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
