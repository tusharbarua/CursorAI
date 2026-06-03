"use client";

import { useEffect, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { Building2, CreditCard, FileText, PenLine, Shield, Users } from "lucide-react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { useCanPerformAction } from "@/hooks/use-can-action";
import type { ApiSuccessResponse, Organization } from "@/types/api";

interface CompanyPayload {
  organization: Organization;
  settings: Record<string, Record<string, string>>;
}

export default function SettingsPage() {
  const queryClient = useQueryClient();
  const [org, setOrg] = useState<Partial<Organization>>({});
  const canUpdateOrganization = useCanPerformAction(ACTION_PERMISSIONS.settings.organization);
  const canUpdateFinancialSettings = useCanPerformAction(ACTION_PERMISSIONS.settings.financial);

  const { data, isLoading } = useQuery({
    queryKey: ["company-settings"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<CompanyPayload>>("/core/company");
      return res.data;
    },
  });

  useEffect(() => {
    if (data?.organization) {
      setOrg(data.organization);
    }
  }, [data]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (canUpdateOrganization) {
        await api.put("/core/company/organization", org);
      }
      if (canUpdateFinancialSettings) {
        await api.put("/core/company/settings", {
          group: "accounting",
          settings: {
            default_vat_rate: String(org.default_vat_rate ?? 15),
            vat_inclusive_pricing: "false",
          },
        });
      }
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["company-settings"] });
      toast.success("Company settings saved");
    },
    onError: () => toast.error("Failed to save settings"),
  });

  if (isLoading) {
    return <div className="p-6 text-muted-foreground">Loading settings…</div>;
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Settings"
        description="Organization profile, VAT configuration, users, and roles"
      />

      <Tabs defaultValue="company">
        <TabsList>
          <TabsTrigger value="company">Company</TabsTrigger>
        </TabsList>

        <TabsContent value="company" className="mt-6">
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <Building2 className="h-5 w-5" />
                Company profile
              </CardTitle>
            </CardHeader>
            <CardContent className="grid gap-6 md:grid-cols-2">
              <div className="space-y-2">
                <Label>Company name</Label>
                <Input
                  value={org.name ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, name: e.target.value })}
                />
              </div>
              <div className="space-y-2">
                <Label>Legal name</Label>
                <Input
                  value={org.legal_name ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, legal_name: e.target.value })}
                />
              </div>
              <div className="space-y-2">
                <Label>TIN</Label>
                <Input
                  value={org.tin_number ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, tin_number: e.target.value })}
                />
              </div>
              <div className="space-y-2">
                <Label>BIN</Label>
                <Input
                  value={org.bin_number ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, bin_number: e.target.value })}
                />
              </div>
              <div className="space-y-2">
                <Label>Email</Label>
                <Input
                  type="email"
                  value={org.email ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, email: e.target.value })}
                />
              </div>
              <div className="space-y-2">
                <Label>Phone</Label>
                <Input
                  value={org.phone ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, phone: e.target.value })}
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>Address</Label>
                <Input
                  value={org.address ?? ""}
                  disabled={!canUpdateOrganization}
                  onChange={(e) => setOrg({ ...org, address: e.target.value })}
                />
              </div>
              <div className="space-y-2">
                <Label>Default VAT rate (%)</Label>
                <Input
                  type="number"
                  step="0.01"
                  value={org.default_vat_rate ?? 15}
                  disabled={!canUpdateFinancialSettings}
                  onChange={(e) =>
                    setOrg({ ...org, default_vat_rate: parseFloat(e.target.value) })
                  }
                />
              </div>
              <div className="space-y-2">
                <Label>Currency</Label>
                <Input value={org.currency ?? "BDT"} disabled />
              </div>
              <div className="md:col-span-2">
                {(canUpdateOrganization || canUpdateFinancialSettings) ? (
                  <Button
                    onClick={() => saveMutation.mutate()}
                    disabled={saveMutation.isPending}
                    className="bg-emerald-600 hover:bg-emerald-500"
                  >
                    Save company settings
                  </Button>
                ) : (
                  <p className="text-sm text-muted-foreground">
                    You have read-only access to company settings.
                  </p>
                )}
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <Link href="/settings/users">
          <Card className="hover:border-emerald-500/50">
            <CardHeader>
              <Users className="h-6 w-6 text-emerald-600" />
              <CardTitle>User Management</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              Create users, assign roles, reset passwords, and manage team access
            </CardContent>
          </Card>
        </Link>
        <Link href="/settings/roles">
          <Card className="hover:border-emerald-500/50">
            <CardHeader>
              <Shield className="h-6 w-6 text-emerald-600" />
              <CardTitle>Roles & permissions</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              Permission matrix for ERP modules
            </CardContent>
          </Card>
        </Link>
        <Link href="/settings/banking">
          <Card className="hover:border-emerald-500/50">
            <CardHeader>
              <CreditCard className="h-6 w-6 text-emerald-600" />
              <CardTitle>Banking details</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              Bank accounts for quotations, proposals, and invoices
            </CardContent>
          </Card>
        </Link>
        <Link href="/settings/quotation-template">
          <Card className="hover:border-emerald-500/50">
            <CardHeader>
              <FileText className="h-6 w-6 text-emerald-600" />
              <CardTitle>Quotation template</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              Logo, watermark, cover image, proposal text, and banking
            </CardContent>
          </Card>
        </Link>
        <Link href="/settings/quotation-signature">
          <Card className="hover:border-emerald-500/50">
            <CardHeader>
              <PenLine className="h-6 w-6 text-emerald-600" />
              <CardTitle>Proposal signature</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              Authorized signatory image and text for quotation proposal pages
            </CardContent>
          </Card>
        </Link>
        <Link href="/settings/quotation-terms">
          <Card className="hover:border-emerald-500/50">
            <CardHeader>
              <FileText className="h-6 w-6 text-emerald-600" />
              <CardTitle>Proposal settings — Terms &amp; conditions</CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              Editable Solar EPC clause library with dynamic validity placeholders
            </CardContent>
          </Card>
        </Link>
      </div>
    </div>
  );
}
