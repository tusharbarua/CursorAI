"use client";

import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { fetchQuotationPdfBlob } from "@/lib/quotation-api";

export function PdfPreview({ quotationId }: { quotationId: number }) {
  const [url, setUrl] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let objectUrl: string | null = null;

    fetchQuotationPdfBlob(quotationId, false)
      .then((blob) => {
        objectUrl = URL.createObjectURL(blob);
        setUrl(objectUrl);
      })
      .catch(() => setError("Failed to load PDF preview"));

    return () => {
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [quotationId]);

  if (error) {
    return <p className="text-sm text-red-500">{error}</p>;
  }

  if (!url) {
    return (
      <div className="flex h-96 items-center justify-center rounded-lg border bg-muted/30">
        <Loader2 className="h-8 w-8 animate-spin text-emerald-600" />
      </div>
    );
  }

  return (
    <iframe
      src={url}
      title="Quotation PDF preview"
      className="h-[800px] w-full rounded-lg border bg-white"
    />
  );
}
