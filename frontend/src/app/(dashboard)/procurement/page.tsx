"use client";

import Link from "next/link";
import {
  ClipboardList,
  FileSpreadsheet,
  Package,
  Scale,
  Truck,
} from "lucide-react";
import { PageHeader } from "@/components/shared/page-header";
import { ProcurementDashboard } from "@/components/procurement/procurement-dashboard";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useQuery } from "@tanstack/react-query";
import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";
import type { ProcurementDashboardStats } from "@/types/procurement";

const modules = [
  {
    title: "PO general terms",
    description: "Default purchase order terms & conditions for PDF export",
    href: "/procurement/settings/po-terms",
    icon: ClipboardList,
  },
  {
    title: "Purchase orders",
    description: "PO creation, approval workflow, PDF export, and supplier email",
    href: "/procurement/purchase-orders",
    icon: FileSpreadsheet,
  },
  {
    title: "Supplier quotations",
    description: "Multi-vendor comparison, scoring, and PO conversion",
    href: "/procurement/supplier-quotations",
    icon: Scale,
  },
  {
    title: "Goods received (GRN)",
    description: "Partial/full receipt, batches, serials, and stock intake",
    href: "/procurement/grn",
    icon: Package,
  },
  {
    title: "Suppliers",
    description: "Vendor master, AP ledger, aging, and payment terms",
    href: "/procurement/suppliers",
    icon: Truck,
  },
  {
    title: "Vendor bills",
    description: "AP from GRN, VAT input, and supplier payments",
    href: "/procurement/vendor-bills",
    icon: ClipboardList,
  },
];

function ProcurementHubContent() {
  const { data: stats } = useQuery({
    queryKey: ["procurement-dashboard"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProcurementDashboardStats>>(
        "/procurement/purchase-orders/dashboard-stats"
      );
      return res.data;
    },
  });

  return (
    <>
      <ProcurementDashboard stats={stats} />
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {modules.map((m) => (
          <Link key={m.href + m.title} href={m.href}>
            <Card className="h-full transition-colors hover:border-emerald-500/50 hover:bg-muted/30">
              <CardHeader>
                <m.icon className="mb-2 h-8 w-8 text-emerald-600" />
                <CardTitle className="text-lg">{m.title}</CardTitle>
                <CardDescription>{m.description}</CardDescription>
              </CardHeader>
            </Card>
          </Link>
        ))}
      </div>
    </>
  );
}

export default function ProcurementPage() {
  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Procurement"
        description="Suppliers, RFQs, purchase orders, GRN, and vendor bills"
      />
      <ProcurementHubContent />
    </div>
  );
}
