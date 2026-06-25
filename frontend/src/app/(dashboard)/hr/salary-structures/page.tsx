"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { formatBdt } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { Employee } from "@/types/hr";
import { useState } from "react";

export default function SalaryStructuresPage() {
  const [page, setPage] = useState(1);

  const { data, isLoading } = useQuery({
    queryKey: ["hr-salary-structures", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Employee>>("/hr/employees", {
        params: { page, per_page: 25, is_active: true },
      });
      return res;
    },
  });

  const hasSensitive = data?.data?.some((e) => e.can_view_sensitive);

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Salary structures"
        description="Employee compensation overview (sensitive data requires payroll access)"
      />

      {!hasSensitive && !isLoading && (
        <p className="text-sm text-muted-foreground">
          Salary details are hidden. Users with payroll or HR financial access can view
          compensation data.
        </p>
      )}

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Code</TableHead>
              <TableHead>Employee</TableHead>
              <TableHead>Department</TableHead>
              {hasSensitive && <TableHead className="text-right">Gross</TableHead>}
              {hasSensitive && <TableHead className="text-right">Net</TableHead>}
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={hasSensitive ? 5 : 3} className="text-center text-muted-foreground">
                  Loading…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={hasSensitive ? 5 : 3} className="text-center text-muted-foreground">
                  No employees found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((employee) => (
              <TableRow key={employee.id}>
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
                    {employee.full_name ?? employee.first_name}
                  </Link>
                </TableCell>
                <TableCell>{employee.department?.name ?? "—"}</TableCell>
                {hasSensitive && (
                  <>
                    <TableCell className="text-right tabular-nums">
                      {employee.can_view_sensitive && employee.salary?.gross_salary != null
                        ? formatBdt(employee.salary.gross_salary)
                        : "—"}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {employee.can_view_sensitive && employee.salary?.net_salary != null
                        ? formatBdt(employee.salary.net_salary)
                        : "—"}
                    </TableCell>
                  </>
                )}
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>
    </div>
  );
}
