"use client";

import { useQuery } from "@tanstack/react-query";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import api from "@/lib/api";
import type { ApiSuccessResponse } from "@/types/api";
import type { QuotationTerms } from "@/types/quotations";

export default function QuotationTermsSettingsPage() {
  const { data: termsList, isLoading } = useQuery({
    queryKey: ["quotation-terms-full"],
    queryFn: async () => {
      const { data } = await api.get<ApiSuccessResponse<QuotationTerms[]>>("/sales/quotation-terms");
      const detailed = await Promise.all(
        data.data.map(async (t) => {
          const { data: d } = await api.get<ApiSuccessResponse<QuotationTerms>>(`/sales/quotation-terms/${t.id}`);
          return d.data;
        })
      );
      return detailed;
    },
  });

  if (isLoading) return <div className="p-6">Loading terms…</div>;

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Terms & conditions"
        description="Reusable Solar EPC clauses attached automatically to quotations"
      />

      {termsList?.map((terms) => (
        <Card key={terms.id}>
          <CardHeader>
            <div className="flex items-center gap-2">
              <CardTitle>{terms.name}</CardTitle>
              {terms.is_default && <Badge className="bg-emerald-600">Default</Badge>}
              <Badge variant="outline">{terms.category}</Badge>
            </div>
            {terms.intro && <p className="text-sm text-muted-foreground">{terms.intro}</p>}
          </CardHeader>
          <CardContent>
            <ol className="list-decimal space-y-4 pl-5">
              {terms.clauses
                ?.filter((c) => c.is_enabled)
                .sort((a, b) => a.sort_order - b.sort_order)
                .map((clause) => (
                  <li key={clause.id ?? clause.title} className="text-sm">
                    <p className="font-medium text-emerald-800">{clause.title}</p>
                    <p className="mt-1 text-muted-foreground whitespace-pre-wrap">{clause.content}</p>
                  </li>
                ))}
            </ol>
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
