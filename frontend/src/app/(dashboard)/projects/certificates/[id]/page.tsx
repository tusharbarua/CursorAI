"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Download, ExternalLink, Pencil, Trash2 } from "lucide-react";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useState } from "react";
import { toast } from "sonner";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useCanDeleteCertificate, useCanEditCertificate } from "@/hooks/use-can-action";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { downloadInstallationCertificatePdf } from "@/lib/certificate-api";
import { formatDate } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { InstallationCertificate } from "@/types/certificates";

export default function CertificateDetailPage() {
  const params = useParams();
  const router = useRouter();
  const queryClient = useQueryClient();
  const id = params.id as string;
  const canEdit = useCanEditCertificate();
  const canDelete = useCanDeleteCertificate();
  const [deleteOpen, setDeleteOpen] = useState(false);

  const { data: certificate, isLoading } = useQuery({
    queryKey: ["installation-certificate", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<InstallationCertificate>>(
        `/projects/installation-certificates/${id}`
      );
      return res.data;
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async () => {
      await api.delete(`/projects/installation-certificates/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["installation-certificates"] });
      queryClient.invalidateQueries({ queryKey: ["installation-certificates-stats"] });
      toast.success("Certificate deleted");
      router.push("/projects/certificates");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to delete certificate")),
  });

  const handleDownloadPdf = async () => {
    try {
      const blob = await downloadInstallationCertificatePdf(Number(id));
      const url = window.URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = `${certificate?.certificate_number ?? "certificate"}.pdf`;
      anchor.click();
      window.URL.revokeObjectURL(url);
    } catch (error) {
      toast.error(getApiErrorMessage(error, "Failed to download PDF"));
    }
  };

  if (isLoading) {
    return (
      <div className="flex flex-1 flex-col gap-6 p-6">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="h-48 w-full" />
      </div>
    );
  }

  if (!certificate) {
    return (
      <div className="p-6 text-muted-foreground">
        Certificate not found.{" "}
        <Link href="/projects/certificates" className="text-emerald-600 hover:underline">
          Back to list
        </Link>
      </div>
    );
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex flex-wrap items-start gap-3">
        <Button variant="ghost" size="icon" asChild>
          <Link href="/projects/certificates">
            <ArrowLeft className="h-4 w-4" />
          </Link>
        </Button>
        <PageHeader
          title={certificate.certificate_number}
          description={`${certificate.customer_name} · ${formatDate(certificate.installation_date)}`}
          className="min-w-0 flex-1 border-0 pb-0"
        />
        <div className="flex shrink-0 flex-wrap gap-2">
          <Button variant="outline" size="sm" onClick={handleDownloadPdf}>
            <Download className="mr-2 h-4 w-4" />
            Download PDF
          </Button>
          <Button variant="outline" size="sm" asChild>
            <a href={certificate.verification_url} target="_blank" rel="noreferrer">
              <ExternalLink className="mr-2 h-4 w-4" />
              Verify page
            </a>
          </Button>
          {canEdit && (
            <Button variant="outline" size="sm" asChild>
              <Link href={`/projects/certificates/${id}/edit`}>
                <Pencil className="mr-2 h-4 w-4" />
                Edit
              </Link>
            </Button>
          )}
          {canDelete && (
            <Button
              variant="outline"
              size="sm"
              className="text-destructive hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950/30"
              onClick={() => setDeleteOpen(true)}
            >
              <Trash2 className="mr-2 h-4 w-4" />
              Delete
            </Button>
          )}
        </div>
      </div>

      <div className="grid gap-4 md:grid-cols-2">
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Customer</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p className="font-medium">{certificate.customer_name}</p>
            <p className="text-muted-foreground">{certificate.customer_address}</p>
            {certificate.project && (
              <p className="pt-2">
                Project:{" "}
                <Link href={`/projects/${certificate.project.id}`} className="text-emerald-700 hover:underline dark:text-emerald-400">
                  {certificate.project.project_code}
                </Link>
              </p>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">System capacity</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Installed DC: {certificate.installed_dc_capacity_display}</p>
            <p>Total AC: {certificate.total_ac_capacity_display}</p>
            <p>Module model: {certificate.module_model_number}</p>
            <p>Inverter model: {certificate.inverter_model_number || "—"}</p>
            <p>
              PV modules: {certificate.pv_module_count} × {certificate.pv_module_size_wp} Wp
            </p>
            <p>
              Inverters: {certificate.inverter_count} × {certificate.inverter_ac_capacity_kw} kW
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Location & verification</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Installation date: {formatDate(certificate.installation_date)}</p>
            {certificate.latitude != null && certificate.longitude != null && (
              <>
                <p>
                  Coordinates: {certificate.latitude}, {certificate.longitude}
                </p>
                <p>DMS: {certificate.coordinates_dms ?? "—"}</p>
              </>
            )}
            <p className="break-all pt-2 text-emerald-700 dark:text-emerald-400">{certificate.verification_url}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Audit</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Created by: {certificate.creator?.name ?? "—"}</p>
            <p>Created at: {certificate.created_at ? formatDate(certificate.created_at) : "—"}</p>
            <p>Updated by: {certificate.updater?.name ?? "—"}</p>
            <p>Updated at: {certificate.updated_at ? formatDate(certificate.updated_at) : "—"}</p>
            <p>Status: {certificate.status}</p>
          </CardContent>
        </Card>
      </div>

      {canDelete && (
        <ConfirmDialog
          open={deleteOpen}
          onOpenChange={setDeleteOpen}
          title="Delete this certificate?"
          description={
            <>
              You are about to permanently remove certificate{" "}
              <span className="font-medium text-foreground">{certificate.certificate_number}</span>. This action
              cannot be undone.
            </>
          }
          confirmLabel="Delete certificate"
          cancelLabel="Keep certificate"
          isConfirming={deleteMutation.isPending}
          onConfirm={() => deleteMutation.mutate()}
        />
      )}
    </div>
  );
}
