"use client";

import { useQuery } from "@tanstack/react-query";
import { CheckCircle2, ShieldCheck, XCircle } from "lucide-react";
import { useParams } from "next/navigation";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { getResolvedApiBaseUrl } from "@/lib/api-base-url";
import type { ApiSuccessResponse } from "@/types/api";
import type { PublicCertificateVerification } from "@/types/certificates";

async function fetchVerification(certificateNumber: string): Promise<PublicCertificateVerification> {
  const response = await fetch(
    `${getResolvedApiBaseUrl()}/public/certificate/verify/${encodeURIComponent(certificateNumber)}`,
    { headers: { Accept: "application/json" } }
  );
  const payload = await response.json();
  if (!response.ok || !payload?.success) {
    throw new Error(payload?.message ?? "Certificate not found");
  }
  return payload.data;
}

export default function PublicCertificateVerifyPage() {
  const params = useParams();
  const certificateNumber = decodeURIComponent(params.number as string);

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["public-certificate-verify", certificateNumber],
    queryFn: () => fetchVerification(certificateNumber),
  });

  return (
    <div className="min-h-screen bg-gradient-to-br from-emerald-50 via-white to-slate-50 px-4 py-10 dark:from-emerald-950/20 dark:via-background dark:to-background">
      <div className="mx-auto max-w-2xl">
        <div className="mb-8 text-center">
          <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-400">
            <ShieldCheck className="h-7 w-7" />
          </div>
          <h1 className="text-2xl font-semibold tracking-tight text-emerald-900 dark:text-emerald-300">
            Alektra Certificate Verification
          </h1>
          <p className="mt-2 text-sm text-muted-foreground">{certificateNumber}</p>
        </div>

        {isLoading && (
          <Card>
            <CardContent className="space-y-3 py-8">
              <Skeleton className="mx-auto h-12 w-12 rounded-full" />
              <Skeleton className="mx-auto h-6 w-48" />
              <Skeleton className="h-4 w-full" />
              <Skeleton className="h-4 w-full" />
            </CardContent>
          </Card>
        )}

        {isError && (
          <Card className="border-rose-200 dark:border-rose-900">
            <CardHeader className="text-center">
              <XCircle className="mx-auto h-12 w-12 text-rose-600" />
              <CardTitle className="text-rose-700 dark:text-rose-400">Verification Failed</CardTitle>
            </CardHeader>
            <CardContent className="text-center text-sm text-muted-foreground">
              {(error as Error)?.message ?? "This certificate could not be verified."}
            </CardContent>
          </Card>
        )}

        {data && (
          <Card className="border-emerald-200 shadow-lg dark:border-emerald-900">
            <CardHeader className="text-center">
              <CheckCircle2 className="mx-auto h-12 w-12 text-emerald-600" />
              <CardTitle className="text-emerald-800 dark:text-emerald-300">{data.title}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
              <div className="grid gap-3 rounded-lg border bg-muted/20 p-4">
                <Row label="Certificate Number" value={data.certificate_number} />
                <Row label="Customer Name" value={data.customer_name} />
                <Row label="Installation Date" value={data.installation_date} />
                <Row label="Installed DC Capacity" value={data.installed_dc_capacity} />
                <Row label="Total AC Capacity" value={data.total_ac_capacity} />
                <Row label="Status" value={data.status} />
                {data.coordinates_dms && <Row label="GPS Location" value={data.coordinates_dms} />}
                <Row label="Issued By" value={data.issued_by} />
              </div>
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
      <span className="text-xs uppercase tracking-wide text-muted-foreground">{label}</span>
      <span className="font-medium text-foreground sm:max-w-[65%] sm:text-right">{value}</span>
    </div>
  );
}
