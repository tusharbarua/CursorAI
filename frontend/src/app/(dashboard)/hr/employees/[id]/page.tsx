"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { PageHeader } from "@/components/shared/page-header";
import { PermissionGate } from "@/components/auth/permission-gate";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt, formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { Employee, EmployeeDocument } from "@/types/hr";

export default function EmployeeDetailPage() {
  const params = useParams();
  const id = params.id as string;
  const router = useRouter();
  const queryClient = useQueryClient();

  const { data: employee, isLoading } = useQuery({
    queryKey: ["hr-employee", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Employee>>(`/hr/employees/${id}`);
      return res.data;
    },
  });
  const { data: documents } = useQuery({
    queryKey: ["hr-employee-documents", id],
    queryFn: async () => {
      const { data: res } = await api.get(`/hr/employees/${id}/documents`);
      return (res.data ?? []) as EmployeeDocument[];
    },
  });

  const uploadMutation = useMutation({
    mutationFn: async (payload: FormData) => {
      await api.post(`/hr/employees/${id}/documents`, payload, {
        headers: { "Content-Type": "multipart/form-data" },
      });
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["hr-employee-documents", id] }),
  });
  const archiveMutation = useMutation({
    mutationFn: async (docId: number) => {
      await api.delete(`/hr/employees/${id}/documents/${docId}`);
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ["hr-employee-documents", id] }),
  });
  const deleteEmployeeMutation = useMutation({
    mutationFn: async () => {
      await api.delete(`/hr/employees/${id}`);
    },
    onSuccess: () => router.push("/hr/employees"),
  });

  const downloadDocument = async (doc: EmployeeDocument) => {
    const res = await api.get(`/hr/employees/${id}/documents/${doc.id}/download`, {
      responseType: "blob",
    });
    const url = window.URL.createObjectURL(res.data);
    const link = document.createElement("a");
    link.href = url;
    link.download = doc.original_file_name ?? `document-${doc.id}`;
    link.click();
    window.URL.revokeObjectURL(url);
  };

  const name =
    employee?.full_name ??
    (employee ? `${employee.first_name} ${employee.last_name ?? ""}`.trim() : "");

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title={isLoading ? "Employee" : name} description={employee?.employee_code}>
        <div className="flex gap-2">
          <Button variant="outline" asChild>
            <Link href="/hr/employees">
              <ArrowLeft className="mr-2 h-4 w-4" />
              Back
            </Link>
          </Button>
          <PermissionGate action={ACTION_PERMISSIONS.employee.update}>
            <Button variant="outline" asChild>
              <Link href={`/hr/employees/${id}/edit`}>Edit</Link>
            </Button>
          </PermissionGate>
          <PermissionGate action={ACTION_PERMISSIONS.employee.delete}>
            <Button
              variant="outline"
              disabled={deleteEmployeeMutation.isPending}
              onClick={() => {
                const confirmed = window.confirm(
                  "Delete Employee\n\nThis employee record will be archived, not permanently removed.\n\nDo you want to continue?"
                );
                if (confirmed) deleteEmployeeMutation.mutate();
              }}
            >
              Delete Employee
            </Button>
          </PermissionGate>
        </div>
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
                  <CardTitle className="text-base">Photo</CardTitle>
                </CardHeader>
                <CardContent>
                  {employee.photo_url ? (
                    <img src={employee.photo_url} alt={name} className="h-28 w-28 rounded-md object-cover" />
                  ) : (
                    <div className="flex h-28 w-28 items-center justify-center rounded-md bg-muted">N/A</div>
                  )}
                </CardContent>
              </Card>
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
                <PermissionGate action={ACTION_PERMISSIONS.employee.update}>
                  <form
                    className="mb-4 grid gap-2 sm:grid-cols-4"
                    onSubmit={(e) => {
                      e.preventDefault();
                      const form = e.currentTarget;
                      const fd = new FormData();
                      const type = (form.elements.namedItem("document_type") as HTMLSelectElement).value;
                      const notes = (form.elements.namedItem("notes") as HTMLInputElement).value;
                      const fileInput = form.elements.namedItem("file") as HTMLInputElement;
                      const file = fileInput.files?.[0];
                      if (!file) return;
                      fd.append("document_type", type);
                      fd.append("notes", notes);
                      fd.append("file", file);
                      uploadMutation.mutate(fd);
                      form.reset();
                    }}
                  >
                    <select name="document_type" className="h-10 rounded-md border px-2">
                      {["nid","passport","cv","appointment_letter","contract","educational_certificate","experience_certificate","salary_revision_letter","warning_letter","clearance_document","other"].map((type) => (
                        <option key={type} value={type}>{type.replace(/_/g, " ")}</option>
                      ))}
                    </select>
                    <Input name="notes" placeholder="Notes" />
                    <Input name="file" type="file" />
                    <Button type="submit" className="bg-emerald-600 hover:bg-emerald-500" disabled={uploadMutation.isPending}>
                      Upload document
                    </Button>
                  </form>
                </PermissionGate>
                <div className="space-y-2">
                  {(documents ?? []).map((doc) => (
                    <div key={doc.id} className="flex items-center justify-between rounded border px-3 py-2 text-sm">
                      <div>
                        <p className="font-medium">{doc.document_type.replace(/_/g, " ")} (v{doc.version})</p>
                        <p className="text-muted-foreground">{doc.original_file_name}</p>
                      </div>
                      <div className="flex gap-2">
                        <Button size="sm" variant="outline" onClick={() => downloadDocument(doc)}>
                          Download
                        </Button>
                        <PermissionGate action={ACTION_PERMISSIONS.employee.delete}>
                          <Button size="sm" variant="outline" disabled={archiveMutation.isPending} onClick={() => archiveMutation.mutate(doc.id)}>
                            Archive
                          </Button>
                        </PermissionGate>
                      </div>
                    </div>
                  ))}
                  {!documents?.length && <p className="text-sm text-muted-foreground">No documents uploaded yet.</p>}
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      )}
    </div>
  );
}
