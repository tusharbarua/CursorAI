"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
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
import api from "@/lib/api";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { Customer } from "@/types/crm";
import type { Quotation } from "@/types/quotations";

export default function NewQuotationPage() {
  const router = useRouter();
  const [customerId, setCustomerId] = useState("");
  const [title, setTitle] = useState("");
  const [creating, setCreating] = useState(false);

  const { data: customers } = useQuery({
    queryKey: ["customers-select"],
    queryFn: async () => {
      const { data } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 100 },
      });
      return data.data;
    },
  });

  const createQuotation = async () => {
    if (!customerId) {
      toast.error("Select a customer");
      return;
    }
    setCreating(true);
    try {
      const today = new Date().toISOString().slice(0, 10);
      const valid = new Date();
      valid.setDate(valid.getDate() + 30);

      const { data: res } = await api.post<ApiSuccessResponse<Quotation>>("/sales/quotations", {
        customer_id: Number(customerId),
        title: title || "Solar EPC Proposal",
        quotation_date: today,
        valid_until: valid.toISOString().slice(0, 10),
        vat_rate: 15,
        vat_inclusive: false,
        lines: [
          {
            description: "Solar PV system supply, installation & commissioning",
            quantity: 1,
            unit: "system",
            unit_price: 0,
            vat_rate: 15,
          },
        ],
      });
      toast.success("Quotation created");
      router.push(`/sales/quotations/${res.data.id}`);
    } catch {
      toast.error("Failed to create quotation");
    } finally {
      setCreating(false);
    }
  };

  return (
    <PermissionGuard permission="sales.quotations.create">
      <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader title="New quotation" description="Start a solar EPC proposal for your customer" />
      <Card className="max-w-lg">
        <CardHeader>
          <CardTitle>Quotation details</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="space-y-2">
            <Label>Customer *</Label>
            <Select value={customerId} onValueChange={setCustomerId}>
              <SelectTrigger>
                <SelectValue placeholder="Select customer" />
              </SelectTrigger>
              <SelectContent>
                {customers?.map((c) => (
                  <SelectItem key={c.id} value={String(c.id)}>
                    {c.code} — {c.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="space-y-2">
            <Label>Proposal title</Label>
            <Input
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              placeholder="5kW Rooftop On-Grid Solar Proposal"
            />
          </div>
          <Button
            className="w-full bg-emerald-600 hover:bg-emerald-500"
            disabled={creating}
            onClick={createQuotation}
          >
            Create & open builder
          </Button>
        </CardContent>
      </Card>
      </div>
    </PermissionGuard>
  );
}
