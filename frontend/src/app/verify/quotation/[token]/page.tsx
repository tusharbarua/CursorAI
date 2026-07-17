"use client";

import { useQuery } from "@tanstack/react-query";
import { CheckCircle2, Download, ShieldCheck, XCircle } from "lucide-react";
import { useParams } from "next/navigation";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { getResolvedApiBaseUrl } from "@/lib/api-base-url";

interface PublicQuotationVerification {
  status: string;
  title: string;
  verified: boolean;
  quotation_number?: string;
  revision_number?: number;
  customer_name?: string;
  project_title?: string;
  project_location?: string;
  quotation_date?: string;
  valid_until?: string;
  quotation_status?: string;
  total_amount?: number | null;
  currency?: string;
  company_name?: string;
  issued_by?: string;
  document_hash?: string | null;
  issued_at?: string | null;
  has_issued_pdf?: boolean;
  pdf_available?: boolean;
  message?: string;
}

async function fetchVerification(token: string): Promise<PublicQuotationVerification> {
  const response = await fetch(
    `${getResolvedApiBaseUrl()}/public/quotations/verify/${encodeURIComponent(token)}`,
    { headers: { Accept: "application/json" } }
  );
  const payload = await response.json();
  if (!response.ok || !payload?.success) {
    throw new Error(payload?.message ?? "Verification failed");
  }
  return payload.data;
}

export default function PublicQuotationVerifyPage() {
  const params = useParams();
  const token = decodeURIComponent(params.token as string);

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["public-quotation-verify", token],
    queryFn: () => fetchVerification(token),
  });

  const statusColor =
    data?.status === "valid"
      ? "text-emerald-700"
      : data?.status === "expired" || data?.status === "superseded"
        ? "text-amber-700"
        : data?.status === "integrity_failed" || data?.status === "revoked" || data?.status === "not_found"
          ? "text-rose-700"
          : "text-slate-700";

  return (
    <div className="min-h-screen bg-gradient-to-br from-emerald-50 via-white to-slate-50 px-4 py-10">
      <div className="mx-auto max-w-2xl">
        <div className="mb-8 text-center">
          <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
            <ShieldCheck className="h-7 w-7" />
          </div>
          <h1 className="text-2xl font-semibold tracking-tight text-emerald-900">
            Alektra Quotation Verification
          </h1>
          <p className="mt-2 text-sm text-muted-foreground">Official document authenticity check</p>
        </div>

        {isLoading && (
          <Card>
            <CardContent className="space-y-3 py-8">
              <Skeleton className="mx-auto h-12 w-12 rounded-full" />
              <Skeleton className="mx-auto h-6 w-48" />
              <Skeleton className="h-4 w-full" />
            </CardContent>
          </Card>
        )}

        {isError && (
          <Card className="border-rose-200">
            <CardHeader className="text-center">
              <XCircle className="mx-auto h-12 w-12 text-rose-600" />
              <CardTitle className="text-rose-700">Verification Failed</CardTitle>
            </CardHeader>
            <CardContent className="text-center text-sm text-muted-foreground">
              {(error as Error)?.message ?? "This quotation could not be verified."}
            </CardContent>
          </Card>
        )}

        {data && (
          <Card className="border-emerald-200 shadow-lg">
            <CardHeader className="text-center">
              {data.verified ? (
                <CheckCircle2 className="mx-auto h-12 w-12 text-emerald-600" />
              ) : (
                <XCircle className="mx-auto h-12 w-12 text-amber-600" />
              )}
              <CardTitle className={statusColor}>{data.title}</CardTitle>
              {data.message && <p className="text-sm text-muted-foreground">{data.message}</p>}
            </CardHeader>
            <CardContent className="space-y-4 text-sm">
              {data.quotation_number && (
                <div className="grid gap-3 rounded-lg border bg-muted/20 p-4">
                  <Row label="Quotation Reference" value={data.quotation_number} />
                  {data.revision_number != null && <Row label="Revision" value={String(data.revision_number)} />}
                  {data.customer_name && <Row label="Customer" value={data.customer_name} />}
                  {data.project_title && <Row label="Project" value={data.project_title} />}
                  {data.quotation_date && <Row label="Issue Date" value={data.quotation_date} />}
                  {data.valid_until && <Row label="Valid Until" value={data.valid_until} />}
                  {data.quotation_status && <Row label="Status" value={data.quotation_status} />}
                  {data.total_amount != null && (
                    <Row
                      label="Total Amount"
                      value={`${data.currency ?? "BDT"} ${Number(data.total_amount).toLocaleString()}`}
                    />
                  )}
                  {data.company_name && <Row label="Company" value={data.company_name} />}
                  {data.issued_by && <Row label="Issued By" value={data.issued_by} />}
                  {data.document_hash && (
                    <Row label="Document Fingerprint (SHA-256)" value={data.document_hash} />
                  )}
                  {data.issued_at && <Row label="PDF Issued At" value={new Date(data.issued_at).toLocaleString()} />}
                </div>
              )}

              {data.pdf_available && (
                <div className="flex justify-center">
                  <Button asChild className="bg-emerald-600 hover:bg-emerald-500">
                    <a
                      href={`${getResolvedApiBaseUrl()}/public/quotations/verify/${encodeURIComponent(token)}/pdf`}
                      target="_blank"
                      rel="noreferrer"
                    >
                      <Download className="mr-2 h-4 w-4" />
                      View issued PDF
                    </a>
                  </Button>
                </div>
              )}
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
      <span className="break-all font-medium text-foreground sm:max-w-[65%] sm:text-right">{value}</span>
    </div>
  );
}
