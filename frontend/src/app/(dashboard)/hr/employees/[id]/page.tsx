"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { PageHeader } from "@/components/shared/page-header";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { Employee } from "@/types/hr";

export default function EmployeeDetailPage() {
  const params = useParams();
  const id = params.id as string;

  const { data: employee, isLoading } = useQuery({
    queryKey: ["hr-employee", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Employee>>(`/hr/employees/${id}`);
      return res.data;
    },
  });

  const name =
    employee?.full_name ??
    (employee ? `${employee.first_name} ${employee.last_name ?? ""}`.trim() : "");

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title={isLoading ? "Employee" : name} description={employee?.employee_code}>
        <Button variant="outline" asChild>
          <Link href="/hr/employees">
            <ArrowLeft className="mr-2 h-4 w-4" />
            Back
          </Link>
        </Button>
      </PageHeader>

      {isLoading && <Skeleton className="h-48 w-full" />}

      {!isLoading && employee && (
        <Tabs defaultValue="overview">
          <TabsList>
            <TabsTrigger value="overview">Overview</TabsTrigger>
            {employee.can_view_sensitive && <TabsTrigger value="salary">Salary</TabsTrigger>}
            <TabsTrigger value="documents">Documents</TabsTrigger>
          </TabsList>

          <TabsContent value="overview" className="mt-6">
            <div className="grid gap-4 md:grid-cols-2">
              <Card>
                <CardHeader>
                  <CardTitle className="text-base">Personal</CardTitle>
                </CardHeader>
                <CardContent className="space-y-2 text-sm">
                  <p>
                    <span className="text-muted-foreground">Email:</span> {employee.email ?? "—"}
                  </p>
                  <p>
                    <span className="text-muted-foreground">Phone:</span> {employee.phone ?? "—"}
                  </p>
                  <p>
                    <span className="text-muted-foreground">Status:</span>{" "}
                    <StatusBadge
                      status={employee.employment_status ?? (employee.is_active ? "active" : "inactive")}
                    />
                  </p>
                </CardContent>
              </Card>
              <Card>
                <CardHeader>
                  <CardTitle className="text-base">Official</CardTitle>
                </CardHeader>
                <CardContent className="space-y-2 text-sm">
                  <p>
                    <span className="text-muted-foreground">Department:</span>{" "}
                    {employee.department?.name ?? "—"}
                  </p>
                  <p>
                    <span className="text-muted-foreground">Designation:</span>{" "}
                    {employee.designation?.name ?? "—"}
                  </p>
                  <p>
                    <span className="text-muted-foreground">Join date:</span>{" "}
                    {employee.join_date ? formatDate(employee.join_date) : "—"}
                  </p>
                  <p>
                    <span className="text-muted-foreground">Type:</span>{" "}
                    <span className="capitalize">{employee.employment_type ?? "—"}</span>
                  </p>
                  <p>
                    <span className="text-muted-foreground">Location:</span>{" "}
                    {employee.work_location ?? "—"}
                  </p>
                </CardContent>
              </Card>
            </div>
          </TabsContent>

          {employee.can_view_sensitive && (
            <TabsContent value="salary" className="mt-6">
              <Card>
                <CardHeader>
                  <CardTitle className="text-base">Salary structure</CardTitle>
                </CardHeader>
                <CardContent>
                  {employee.salary ? (
                    <dl className="grid gap-3 sm:grid-cols-2">
                      {(
                        [
                          ["basic_salary", "Basic"],
                          ["house_rent", "House rent"],
                          ["medical_allowance", "Medical"],
                          ["transport_allowance", "Transport"],
                          ["gross_salary", "Gross"],
                          ["provident_fund", "PF"],
                          ["tax_deduction", "Tax"],
                          ["net_salary", "Net"],
                        ] as const
                      ).map(([key, label]) => (
                        <div key={key}>
                          <dt className="text-sm text-muted-foreground">{label}</dt>
                          <dd className="font-medium tabular-nums">
                            {employee.salary?.[key] != null
                              ? formatBdt(employee.salary[key]!)
                              : "—"}
                          </dd>
                        </div>
                      ))}
                    </dl>
                  ) : (
                    <p className="text-sm text-muted-foreground">No salary data on file.</p>
                  )}
                </CardContent>
              </Card>
            </TabsContent>
          )}

          <TabsContent value="documents" className="mt-6">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Documents</CardTitle>
              </CardHeader>
              <CardContent>
                <p className="text-sm text-muted-foreground">
                  Employee document upload and versioning will be integrated with the Documents
                  module. Attach NID, contracts, and certificates here in a future release.
                </p>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      )}
    </div>
  );
}
