"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { Save } from "lucide-react";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { PageHeader } from "@/components/shared/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Textarea } from "@/components/ui/textarea";
import { useAuthBootstrap } from "@/hooks/use-auth-bootstrap";
import { useIsSuperAdmin } from "@/hooks/use-can-action";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import type { ApiSuccessResponse } from "@/types/api";

interface ProcurementSettings {
  po_general_terms: string;
}

export default function ProcurementPoTermsPage() {
  const queryClient = useQueryClient();
  const { isLoading: authLoading } = useAuthBootstrap();
  const isSuperAdmin = useIsSuperAdmin();
  const [terms, setTerms] = useState("");

  const { data, isLoading } = useQuery({
    queryKey: ["procurement-settings"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<ProcurementSettings>>("/procurement/settings");
      return res.data;
    },
  });

  useEffect(() => {
    if (data?.po_general_terms) {
      setTerms(data.po_general_terms);
    }
  }, [data]);

  const saveMutation = useMutation({
    mutationFn: async () => {
      await api.put("/procurement/settings/po-terms", { po_general_terms: terms });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["procurement-settings"] });
      toast.success("Default PO terms saved");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save terms")),
  });

  if (authLoading || isLoading) {
    return <div className="p-6">Loading procurement settings…</div>;
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="PO general terms"
        description="Default terms &amp; conditions included on all purchase order PDFs"
      />

      {!isSuperAdmin && (
        <p className="text-sm text-muted-foreground">Only Super Admin can edit default PO terms.</p>
      )}

      <Card className="max-w-3xl">
        <CardHeader>
          <CardTitle>General terms &amp; conditions</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <Textarea
            value={terms}
            onChange={(e) => setTerms(e.target.value)}
            disabled={!isSuperAdmin}
            rows={16}
            className="font-mono text-sm"
          />
          {isSuperAdmin && (
            <Button
              className="bg-emerald-600 hover:bg-emerald-500"
              onClick={() => saveMutation.mutate()}
              disabled={saveMutation.isPending}
            >
              <Save className="mr-2 h-4 w-4" />
              Save default terms
            </Button>
          )}
        </CardContent>
      </Card>

      <p className="text-xs text-muted-foreground">
        <Link href="/procurement" className="text-emerald-600 hover:underline">
          Back to procurement
        </Link>
        {" · "}
        Individual POs can override these terms on the Terms tab.
      </p>
    </div>
  );
}
