"use client";

import { useQuery } from "@tanstack/react-query";
import { Award, Plus } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { useCanPerformAction } from "@/hooks/use-can-action";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatDate } from "@/lib/format";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { InstallationCertificate, InstallationCertificateStats } from "@/types/certificates";

export default function CertificatesPage() {
  const [search, setSearch] = useState("");
  const [installationDate, setInstallationDate] = useState("");
  const [page, setPage] = useState(1);
  const canCreate = useCanPerformAction(ACTION_PERMISSIONS.certificate.create);

  const { data: stats } = useQuery({
    queryKey: ["installation-certificates-stats"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<InstallationCertificateStats>>(
        "/projects/installation-certificates/stats"
      );
      return res.data;
    },
  });

  const { data, isLoading } = useQuery({
    queryKey: ["installation-certificates", search, installationDate, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<InstallationCertificate>>(
        "/projects/installation-certificates",
        {
          params: {
            search: search || undefined,
            installation_date: installationDate || undefined,
            page,
            per_page: 20,
          },
        }
      );
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Certificates"
        description="Official solar installation certificates with QR verification"
      >
        {canCreate && (
          <Button asChild className="bg-emerald-600 hover:bg-emerald-500">
            <Link href="/projects/certificates/new">
              <Plus className="mr-2 h-4 w-4" />
              New certificate
            </Link>
          </Button>
        )}
      </PageHeader>

      <div className="grid gap-4 md:grid-cols-3">
        <Card className="border-emerald-200/60 bg-emerald-50/30 dark:border-emerald-900 dark:bg-emerald-950/20">
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Total certificates</CardTitle>
          </CardHeader>
          <CardContent className="text-2xl font-semibold tabular-nums">{stats?.total_certificates ?? 0}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Certificates this year</CardTitle>
          </CardHeader>
          <CardContent className="text-2xl font-semibold tabular-nums">{stats?.certificates_this_year ?? 0}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">Installed capacity certified</CardTitle>
          </CardHeader>
          <CardContent className="text-2xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">
            {(stats?.installed_capacity_certified_kwp ?? 0).toFixed(2)} kWp
          </CardContent>
        </Card>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput
          value={search}
          onChange={(value) => {
            setSearch(value);
            setPage(1);
          }}
          placeholder="Search number, customer, module model…"
        />
        <Input
          type="date"
          className="w-[180px]"
          value={installationDate}
          onChange={(e) => {
            setInstallationDate(e.target.value);
            setPage(1);
          }}
        />
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Certificate</TableHead>
              <TableHead>Customer</TableHead>
              <TableHead>DC capacity</TableHead>
              <TableHead>AC capacity</TableHead>
              <TableHead>Installation date</TableHead>
              <TableHead>Module model</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Loading certificates…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  No certificates found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((certificate) => (
              <TableRow key={certificate.id} className="hover:bg-muted/50">
                <TableCell className="font-mono text-sm">
                  <Link
                    href={`/projects/certificates/${certificate.id}`}
                    className="text-emerald-700 hover:underline dark:text-emerald-400"
                  >
                    {certificate.certificate_number}
                  </Link>
                </TableCell>
                <TableCell>{certificate.customer_name}</TableCell>
                <TableCell>{certificate.installed_dc_capacity_display}</TableCell>
                <TableCell>{certificate.total_ac_capacity_display}</TableCell>
                <TableCell>{formatDate(certificate.installation_date)}</TableCell>
                <TableCell className="text-sm text-muted-foreground">{certificate.module_model_number}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>

      {!!stats?.latest_certificates?.length && (
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="flex items-center gap-2 text-base">
              <Award className="h-4 w-4 text-emerald-600" />
              Latest certificates
            </CardTitle>
          </CardHeader>
          <CardContent className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {stats.latest_certificates.map((certificate) => (
              <Link
                key={certificate.id}
                href={`/projects/certificates/${certificate.id}`}
                className="rounded-lg border bg-muted/20 px-4 py-3 transition-colors hover:border-emerald-500/40 hover:bg-emerald-50/40 dark:hover:bg-emerald-950/20"
              >
                <div className="font-mono text-sm text-emerald-700 dark:text-emerald-400">
                  {certificate.certificate_number}
                </div>
                <div className="mt-1 font-medium">{certificate.customer_name}</div>
                <div className="mt-1 text-xs text-muted-foreground">
                  {certificate.installed_dc_capacity_display} · {formatDate(certificate.installation_date)}
                </div>
              </Link>
            ))}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
