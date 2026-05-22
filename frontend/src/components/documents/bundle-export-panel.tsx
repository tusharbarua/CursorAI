"use client";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { BUNDLE_TYPES, type BundleType } from "@/types/documents";
import { useState } from "react";

export function BundleExportPanel({
  onGenerate,
  loading,
}: {
  onGenerate: (type: BundleType) => Promise<{ download_url?: string } | void>;
  loading?: boolean;
}) {
  const [bundleType, setBundleType] = useState<BundleType>("handover");
  const [lastUrl, setLastUrl] = useState<string | null>(null);

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Export document bundle</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <Select value={bundleType} onValueChange={(v) => setBundleType(v as BundleType)}>
          <SelectTrigger>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {BUNDLE_TYPES.map((b) => (
              <SelectItem key={b.value} value={b.value}>
                {b.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Button
          className="w-full bg-emerald-600 hover:bg-emerald-500"
          disabled={loading}
          onClick={async () => {
            const res = await onGenerate(bundleType);
            if (res && "download_url" in res && res.download_url) {
              setLastUrl(res.download_url);
            }
          }}
        >
          Generate ZIP package
        </Button>
        {lastUrl && (
          <Button variant="outline" className="w-full" asChild>
            <a href={lastUrl} download>
              Download latest bundle
            </a>
          </Button>
        )}
        <p className="text-xs text-muted-foreground">
          Bundles include categorized PDFs/images plus a manifest PDF for utility or client submission.
        </p>
      </CardContent>
    </Card>
  );
}
