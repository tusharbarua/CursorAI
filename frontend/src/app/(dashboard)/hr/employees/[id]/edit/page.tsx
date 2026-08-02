"use client";

import { useMutation, useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import api from "@/lib/api";
import { getApiFieldErrors } from "@/lib/api-error";
import { appendBooleanFormValue } from "@/lib/employee-form-payload";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Department, Designation, Employee } from "@/types/hr";

export default function EditEmployeePage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;
  const [isActive, setIsActive] = useState(true);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const { data: employee } = useQuery({
    queryKey: ["hr-employee-edit", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Employee>>(`/hr/employees/${id}`);
      return res.data;
    },
  });

  useEffect(() => {
    if (employee) {
      setIsActive(employee.is_active !== false);
    }
  }, [employee]);

  const { data: departments } = useQuery({
    queryKey: ["hr-departments-all"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Department>>("/hr/departments", {
        params: { per_page: 100, is_active: true },
      });
      return res.data;
    },
  });
  const { data: designations } = useQuery({
    queryKey: ["hr-designations-all"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Designation>>("/hr/designations", {
        params: { per_page: 100, is_active: true },
      });
      return res.data;
    },
  });

  const updateMutation = useMutation({
    mutationFn: async (form: HTMLFormElement) => {
      const fd = new FormData(form);
      // Unchecked HTML checkboxes are omitted — always send explicit "1"/"0".
      fd.delete("is_active");
      appendBooleanFormValue(fd, "is_active", isActive);
      await api.post(`/hr/employees/${id}?_method=PUT`, fd, {
        headers: { "Content-Type": "multipart/form-data" },
      });
    },
    onSuccess: () => {
      setFieldErrors({});
      toast.success("Employee updated");
      router.push(`/hr/employees/${id}`);
    },
    onError: (error) => {
      const errors = getApiFieldErrors(error);
      setFieldErrors(errors);
      if (errors.is_active || Object.keys(errors).length > 0) {
        toast.error("Please correct the highlighted employee fields.");
        return;
      }
      toast.error("Failed to update employee");
    },
  });

  if (!employee) return null;

  const filteredDesignations =
    (designations ?? []).filter(
      (d) => !employee.department_id || !d.department_id || d.department_id === employee.department_id
    ) ?? [];

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Edit employee" description={employee.employee_code}>
        <Button variant="outline" asChild>
          <Link href={`/hr/employees/${id}`}>Back</Link>
        </Button>
      </PageHeader>

      <form
        className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
        onSubmit={(e) => {
          e.preventDefault();
          updateMutation.mutate(e.currentTarget);
        }}
      >
        <div className="space-y-2">
          <Label>First name</Label>
          <Input name="first_name" defaultValue={employee.first_name} required />
          {fieldErrors.first_name && (
            <p className="text-xs text-destructive">{fieldErrors.first_name}</p>
          )}
        </div>
        <div className="space-y-2">
          <Label>Last name</Label>
          <Input name="last_name" defaultValue={employee.last_name ?? ""} />
        </div>
        <div className="space-y-2">
          <Label>Department</Label>
          <select
            name="department_id"
            defaultValue={employee.department_id ? String(employee.department_id) : ""}
            className="h-10 w-full rounded-md border px-3"
          >
            <option value="">Select department</option>
            {(departments ?? []).map((d) => (
              <option key={d.id} value={String(d.id)}>
                {d.name}
              </option>
            ))}
          </select>
        </div>
        <div className="space-y-2">
          <Label>Designation</Label>
          <select
            name="designation_id"
            defaultValue={employee.designation_id ? String(employee.designation_id) : ""}
            className="h-10 w-full rounded-md border px-3"
          >
            <option value="">Select designation</option>
            {filteredDesignations.map((d) => (
              <option key={d.id} value={String(d.id)}>
                {d.name}
              </option>
            ))}
          </select>
        </div>
        <div className="space-y-2 sm:col-span-2">
          <Label>Replace photo</Label>
          <Input
            name="photo"
            type="file"
            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
          />
        </div>
        <div className="flex items-start gap-3 rounded-md border p-3 sm:col-span-2">
          <Checkbox
            id="is_active"
            checked={isActive}
            onCheckedChange={(checked) => {
              setIsActive(checked === true);
              setFieldErrors((prev) => {
                if (!prev.is_active) return prev;
                const next = { ...prev };
                delete next.is_active;
                return next;
              });
            }}
          />
          <div className="space-y-1">
            <Label htmlFor="is_active">Active</Label>
            <p className="text-xs text-muted-foreground">
              Unchecked is sent as inactive (`0`), not omitted from the request.
            </p>
            {fieldErrors.is_active && (
              <p className="text-xs text-destructive">{fieldErrors.is_active}</p>
            )}
          </div>
        </div>
        <div className="sm:col-span-2">
          <Button
            type="submit"
            className="bg-emerald-600 hover:bg-emerald-500"
            disabled={updateMutation.isPending}
          >
            {updateMutation.isPending ? "Saving..." : "Save changes"}
          </Button>
        </div>
      </form>
    </div>
  );
}
