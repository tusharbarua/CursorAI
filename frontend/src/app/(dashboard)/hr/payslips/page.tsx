"use client";

import { useQuery } from "@tanstack/react-query";
import { Download } from "lucide-react";
import { useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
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
import type { Payslip } from "@/types/hr";

const MONTHS = [
  "Jan", "Feb", "Mar", "Apr", "May", "Jun",
  "Jul", "Aug", "Sep", "Oct", "Nov", "Dec",
];

async function downloadPayslipPdf(id: number, label: string) {
  try {
    const { data } = await api.get(`/hr/payslips/${id}/pdf`, { responseType: "blob" });
    const url = URL.createObjectURL(data as Blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `payslip-${label}.pdf`;
    a.click();
    URL.revokeObjectURL(url);
    toast.success("Payslip downloaded");
  } catch {
    toast.error("Failed to download payslip");
  }
}

export default function PayslipsPage() {
  const [page, setPage] = useState(1);
  const [downloadingId, setDownloadingId] = useState<number | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ["hr-payslips", page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Payslip>>("/hr/payslips", {
        params: { page, per_page: 25 },
      });
      return res;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="Payslips" description="Employee payslips and PDF download" />

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Employee</TableHead>
              <TableHead>Period</TableHead>
              <TableHead className="text-right">Gross</TableHead>
              <TableHead className="text-right">Deductions</TableHead>
              <TableHead className="text-right">Net payable</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">PDF</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Loading payslips…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  No payslips found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((slip) => {
              const label = `${slip.employee?.employee_code ?? slip.employee_id}-${MONTHS[slip.month - 1]}-${slip.year}`;
              return (
                <TableRow key={slip.id}>
                  <TableCell className="font-medium">
                    {slip.employee?.full_name ?? slip.employee?.first_name ?? `#${slip.employee_id}`}
                  </TableCell>
                  <TableCell>
                    {MONTHS[slip.month - 1]} {slip.year}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">{formatBdt(slip.gross_salary)}</TableCell>
                  <TableCell className="text-right tabular-nums">{formatBdt(slip.total_deduction)}</TableCell>
                  <TableCell className="text-right tabular-nums font-medium">
                    {formatBdt(slip.net_payable)}
                  </TableCell>
                  <TableCell>
                    <StatusBadge status={slip.payment_status} />
                  </TableCell>
                  <TableCell className="text-right">
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={downloadingId === slip.id}
                      onClick={async () => {
                        setDownloadingId(slip.id);
                        await downloadPayslipPdf(slip.id, label);
                        setDownloadingId(null);
                      }}
                    >
                      <Download className="mr-1 h-3 w-3" />
                      PDF
                    </Button>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>
    </div>
  );
}
