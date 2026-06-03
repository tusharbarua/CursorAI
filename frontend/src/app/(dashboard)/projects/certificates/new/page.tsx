"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { toast } from "sonner";
import { PermissionGuard } from "@/components/auth/permission-guard";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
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
import type { CreateInstallationCertificatePayload, InstallationCertificate } from "@/types/certificates";
import type { Project } from "@/types/projects";

export default function NewCertificatePage() {
  const router = useRouter();
  const [activeTab, setActiveTab] = useState("customer");
  const [submitting, setSubmitting] = useState(false);
  const [customerName, setCustomerName] = useState("");
  const [customerAddress, setCustomerAddress] = useState("");
  const [moduleSize, setModuleSize] = useState("");
  const [moduleCount, setModuleCount] = useState("");
  const [moduleModel, setModuleModel] = useState("");
  const [inverterModel, setInverterModel] = useState("");
  const [inverterKw, setInverterKw] = useState("");
  const [inverterCount, setInverterCount] = useState("");
  const [installationDate, setInstallationDate] = useState(new Date().toISOString().slice(0, 10));
  const [latitude, setLatitude] = useState("");
  const [longitude, setLongitude] = useState("");
  const [projectId, setProjectId] = useState("none");

  const { data: projects } = useQuery({
    queryKey: ["projects-for-certificate"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: { per_page: 100, status: "active" },
      });
      return res.data;
    },
  });

  const installedDcWp = useMemo(
    () => calculateInstalledDcCapacityWp(Number(moduleSize) || 0, Number(moduleCount) || 0),
    [moduleSize, moduleCount]
  );
  const totalAcKw = useMemo(
    () => calculateTotalAcCapacityKw(Number(inverterKw) || 0, Number(inverterCount) || 0),
    [inverterKw, inverterCount]
  );

  const validateForm = (): boolean => {
    if (!customerName.trim() || !customerAddress.trim()) {
      toast.error("Customer name and address are required");
      setActiveTab("customer");
      return false;
    }
    if (!moduleSize || !moduleCount || !moduleModel.trim()) {
      toast.error("Complete all PV module fields");
      setActiveTab("system");
      return false;
    }
    if (!inverterModel.trim()) {
      toast.error("Inverter model number is required");
      setActiveTab("inverter");
      return false;
    }
    if (!inverterKw || !inverterCount) {
      toast.error("Inverter capacity and count are required");
      setActiveTab("inverter");
      return false;
    }
    if (!installationDate) {
      toast.error("Installation date is required");
      setActiveTab("system");
      return false;
    }
    return true;
  };

  const handleSubmit = async () => {
    if (!validateForm()) return;

    setSubmitting(true);
    try {
      const payload: CreateInstallationCertificatePayload = {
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
      };

      const { data: res } = await api.post<ApiSuccessResponse<InstallationCertificate>>(
        "/projects/installation-certificates",
        payload
      );
      toast.success("Installation certificate issued");
      router.push(`/projects/certificates/${res.data.id}`);
    } catch (error) {
      toast.error(getApiErrorMessage(error, "Failed to create certificate"));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <PermissionGuard permission={ACTION_PERMISSIONS.certificate.create.permission}>
      <div className="flex flex-1 flex-col gap-6 p-6">
        <div className="flex items-center gap-3">
          <Button variant="ghost" size="icon" asChild>
            <Link href="/projects/certificates">
              <ArrowLeft className="h-4 w-4" />
            </Link>
          </Button>
          <PageHeader
            title="New installation certificate"
            description="Issue an official solar installation certificate with QR verification"
            className="border-0 pb-0"
          />
        </div>

        <Tabs value={activeTab} onValueChange={setActiveTab} className="w-full">
          <TabsList className="grid w-full max-w-xl grid-cols-3">
            <TabsTrigger value="customer">Customer & site</TabsTrigger>
            <TabsTrigger value="system">PV system</TabsTrigger>
            <TabsTrigger value="inverter">Inverter</TabsTrigger>
          </TabsList>

          <TabsContent value="customer" className="mt-4">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Customer & site</CardTitle>
                <CardDescription>Client identity and optional project link</CardDescription>
              </CardHeader>
              <CardContent className="grid max-w-2xl gap-4">
                <div className="space-y-2">
                  <Label htmlFor="customer_name">Customer name *</Label>
                  <Input id="customer_name" value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="customer_address">Customer address *</Label>
                  <Textarea
                    id="customer_address"
                    value={customerAddress}
                    onChange={(e) => setCustomerAddress(e.target.value)}
                    rows={4}
                  />
                </div>
                <div className="space-y-2">
                  <Label>Project reference (optional)</Label>
                  <Select value={projectId} onValueChange={setProjectId}>
                    <SelectTrigger>
                      <SelectValue placeholder="Link to project" />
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
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="system" className="mt-4">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">PV system</CardTitle>
                <CardDescription>Module sizing and installation date</CardDescription>
              </CardHeader>
              <CardContent className="grid max-w-2xl gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                  <Label htmlFor="module_size">PV module size (Wp) *</Label>
                  <Input id="module_size" type="number" step="0.01" value={moduleSize} onChange={(e) => setModuleSize(e.target.value)} />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="module_count">Number of PV modules *</Label>
                  <Input id="module_count" type="number" value={moduleCount} onChange={(e) => setModuleCount(e.target.value)} />
                </div>
                <div className="sm:col-span-2 rounded-md border bg-muted/30 px-3 py-2 text-sm">
                  Installed solar DC capacity: <strong>{formatDcCapacityKwp(installedDcWp)}</strong>
                </div>
                <div className="space-y-2 sm:col-span-2">
                  <Label htmlFor="module_model">Module model number *</Label>
                  <Input id="module_model" value={moduleModel} onChange={(e) => setModuleModel(e.target.value)} placeholder="e.g. LONGi LR7-72HTH-710M" />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="installation_date">Date of installation *</Label>
                  <Input id="installation_date" type="date" value={installationDate} onChange={(e) => setInstallationDate(e.target.value)} />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="latitude">Latitude</Label>
                  <Input id="latitude" type="number" step="0.000001" value={latitude} onChange={(e) => setLatitude(e.target.value)} />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="longitude">Longitude</Label>
                  <Input id="longitude" type="number" step="0.000001" value={longitude} onChange={(e) => setLongitude(e.target.value)} />
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="inverter" className="mt-4">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Inverter details</CardTitle>
                <CardDescription>Model, capacity, and total AC output</CardDescription>
              </CardHeader>
              <CardContent className="grid max-w-2xl gap-4 sm:grid-cols-2">
                <div className="space-y-2 sm:col-span-2">
                  <Label htmlFor="inverter_model">Inverter model number *</Label>
                  <Input
                    id="inverter_model"
                    name="inverter_model_number"
                    value={inverterModel}
                    onChange={(e) => setInverterModel(e.target.value)}
                    placeholder="e.g. Sungrow SG15RT"
                    autoComplete="off"
                  />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="inverter_kw">Inverter AC capacity (kW) *</Label>
                  <Input id="inverter_kw" type="number" step="0.01" value={inverterKw} onChange={(e) => setInverterKw(e.target.value)} />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="inverter_count">Number of inverters *</Label>
                  <Input id="inverter_count" type="number" value={inverterCount} onChange={(e) => setInverterCount(e.target.value)} />
                </div>
                <div className="sm:col-span-2 rounded-md border bg-emerald-100/40 px-3 py-2 text-sm dark:bg-emerald-950/30">
                  Total AC capacity: <strong>{formatAcCapacityKw(totalAcKw)}</strong>
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>

        <div className="flex justify-end gap-3">
          <Button variant="outline" asChild>
            <Link href="/projects/certificates">Cancel</Link>
          </Button>
          <Button className="bg-emerald-600 hover:bg-emerald-500" disabled={submitting} onClick={handleSubmit}>
            {submitting ? "Issuing…" : "Issue certificate"}
          </Button>
        </div>
      </div>
    </PermissionGuard>
  );
}
