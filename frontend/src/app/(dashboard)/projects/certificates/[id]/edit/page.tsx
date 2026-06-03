"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import { PermissionGuard } from "@/components/auth/permission-guard";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { getApiErrorMessage } from "@/lib/api-error";
import {
  calculateInstalledDcCapacityWp,
  calculateTotalAcCapacityKw,
  formatAcCapacityKw,
  formatDcCapacityKwp,
} from "@/lib/certificate-calculations";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { InstallationCertificate } from "@/types/certificates";
import type { Project } from "@/types/projects";

export default function EditCertificatePage() {
  const params = useParams();
  const router = useRouter();
  const id = params.id as string;
  const [submitting, setSubmitting] = useState(false);

  const { data: certificate, isLoading } = useQuery({
    queryKey: ["installation-certificate", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<InstallationCertificate>>(
        `/projects/installation-certificates/${id}`
      );
      return res.data;
    },
  });

  const { data: projects } = useQuery({
    queryKey: ["projects-for-certificate"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: { per_page: 100 },
      });
      return res.data;
    },
  });

  const [customerName, setCustomerName] = useState("");
  const [customerAddress, setCustomerAddress] = useState("");
  const [moduleSize, setModuleSize] = useState("");
  const [moduleCount, setModuleCount] = useState("");
  const [moduleModel, setModuleModel] = useState("");
  const [inverterModel, setInverterModel] = useState("");
  const [inverterKw, setInverterKw] = useState("");
  const [inverterCount, setInverterCount] = useState("");
  const [installationDate, setInstallationDate] = useState("");
  const [latitude, setLatitude] = useState("");
  const [longitude, setLongitude] = useState("");
  const [projectId, setProjectId] = useState("none");

  useEffect(() => {
    if (!certificate) return;
    setCustomerName(certificate.customer_name);
    setCustomerAddress(certificate.customer_address);
    setModuleSize(String(certificate.pv_module_size_wp));
    setModuleCount(String(certificate.pv_module_count));
    setModuleModel(certificate.module_model_number);
    setInverterModel(certificate.inverter_model_number ?? "");
    setInverterKw(String(certificate.inverter_ac_capacity_kw));
    setInverterCount(String(certificate.inverter_count));
    setInstallationDate(certificate.installation_date);
    setLatitude(certificate.latitude != null ? String(certificate.latitude) : "");
    setLongitude(certificate.longitude != null ? String(certificate.longitude) : "");
    setProjectId(certificate.project_id ? String(certificate.project_id) : "none");
  }, [certificate]);

  const installedDcWp = useMemo(
    () => calculateInstalledDcCapacityWp(Number(moduleSize) || 0, Number(moduleCount) || 0),
    [moduleSize, moduleCount]
  );
  const totalAcKw = useMemo(
    () => calculateTotalAcCapacityKw(Number(inverterKw) || 0, Number(inverterCount) || 0),
    [inverterKw, inverterCount]
  );

  const handleSubmit = async () => {
    setSubmitting(true);
    try {
      await api.put(`/projects/installation-certificates/${id}`, {
        customer_name: customerName.trim(),
        customer_address: customerAddress.trim(),
        pv_module_size_wp: Number(moduleSize),
        pv_module_count: Number(moduleCount),
        module_model_number: moduleModel.trim(),
        inverter_model_number: inverterModel.trim(),
        inverter_ac_capacity_kw: Number(inverterKw),
        inverter_count: Number(inverterCount),
        installation_date: installationDate,
        latitude: latitude ? Number(latitude) : null,
        longitude: longitude ? Number(longitude) : null,
        project_id: projectId !== "none" ? Number(projectId) : null,
      });
      toast.success("Certificate updated");
      router.push(`/projects/certificates/${id}`);
    } catch (error) {
      toast.error(getApiErrorMessage(error, "Failed to update certificate"));
    } finally {
      setSubmitting(false);
    }
  };

  if (isLoading) {
    return (
      <div className="p-6">
        <Skeleton className="h-10 w-64" />
      </div>
    );
  }

  return (
    <PermissionGuard permission={ACTION_PERMISSIONS.certificate.update.permission}>
      <div className="flex flex-1 flex-col gap-6 p-6">
        <div className="flex items-center gap-3">
          <Button variant="ghost" size="icon" asChild>
            <Link href={`/projects/certificates/${id}`}>
              <ArrowLeft className="h-4 w-4" />
            </Link>
          </Button>
          <PageHeader title="Edit certificate" description={certificate?.certificate_number} className="border-0 pb-0" />
        </div>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">Certificate details</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-4 md:grid-cols-2">
            <div className="space-y-2 md:col-span-2">
              <Label>Customer name</Label>
              <Input value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
            </div>
            <div className="space-y-2 md:col-span-2">
              <Label>Customer address</Label>
              <Textarea value={customerAddress} onChange={(e) => setCustomerAddress(e.target.value)} rows={3} />
            </div>
            <div className="space-y-2">
              <Label>PV module size (Wp)</Label>
              <Input type="number" step="0.01" value={moduleSize} onChange={(e) => setModuleSize(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label>Number of modules</Label>
              <Input type="number" value={moduleCount} onChange={(e) => setModuleCount(e.target.value)} />
            </div>
            <div className="md:col-span-2 rounded-md border bg-muted/30 px-3 py-2 text-sm">
              Installed DC capacity: <strong>{formatDcCapacityKwp(installedDcWp)}</strong>
            </div>
            <div className="space-y-2 md:col-span-2">
              <Label>Module model number</Label>
              <Input value={moduleModel} onChange={(e) => setModuleModel(e.target.value)} />
            </div>
            <div className="space-y-2 md:col-span-2">
              <Label>Inverter model number</Label>
              <Input value={inverterModel} onChange={(e) => setInverterModel(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label>Inverter AC capacity (kW)</Label>
              <Input type="number" step="0.01" value={inverterKw} onChange={(e) => setInverterKw(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label>Number of inverters</Label>
              <Input type="number" value={inverterCount} onChange={(e) => setInverterCount(e.target.value)} />
            </div>
            <div className="md:col-span-2 rounded-md border bg-muted/30 px-3 py-2 text-sm">
              Total AC capacity: <strong>{formatAcCapacityKw(totalAcKw)}</strong>
            </div>
            <div className="space-y-2">
              <Label>Installation date</Label>
              <Input type="date" value={installationDate} onChange={(e) => setInstallationDate(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label>Project reference</Label>
              <Select value={projectId} onValueChange={setProjectId}>
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">No linked project</SelectItem>
                  {projects?.map((project) => (
                    <SelectItem key={project.id} value={String(project.id)}>
                      {project.project_code} — {project.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-2">
              <Label>Latitude</Label>
              <Input type="number" step="0.000001" value={latitude} onChange={(e) => setLatitude(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label>Longitude</Label>
              <Input type="number" step="0.000001" value={longitude} onChange={(e) => setLongitude(e.target.value)} />
            </div>
          </CardContent>
        </Card>

        <div className="flex justify-end gap-3">
          <Button variant="outline" asChild>
            <Link href={`/projects/certificates/${id}`}>Cancel</Link>
          </Button>
          <Button className="bg-emerald-600 hover:bg-emerald-500" disabled={submitting} onClick={handleSubmit}>
            {submitting ? "Saving…" : "Save changes"}
          </Button>
        </div>
      </div>
    </PermissionGuard>
  );
}
