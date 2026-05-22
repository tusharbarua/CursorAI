"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { PageHeader } from "@/components/shared/page-header";
import { StatusBadge } from "@/components/shared/status-badge";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import api from "@/lib/api";
import { formatBdt } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { Product } from "@/types/inventory";

export default function ProductDetailPage() {
  const params = useParams();
  const id = params.id as string;

  const { data: product, isLoading } = useQuery({
    queryKey: ["product", id],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<Product>>(
        `/inventory/products/${id}`
      );
      return res.data;
    },
  });

  if (isLoading) {
    return (
      <div className="flex flex-1 flex-col gap-6 p-6">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="h-48 w-full" />
      </div>
    );
  }

  if (!product) {
    return (
      <div className="p-6 text-muted-foreground">
        Product not found.{" "}
        <Link href="/inventory/products" className="text-emerald-600 hover:underline">
          Back to list
        </Link>
      </div>
    );
  }

  const specs = product.specifications ?? {};

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <div className="flex items-center gap-3">
        <Button variant="ghost" size="icon" asChild>
          <Link href="/inventory/products">
            <ArrowLeft className="h-4 w-4" />
          </Link>
        </Button>
        <PageHeader
          title={product.name}
          description={`${product.sku ?? "No SKU"} · ${product.category?.name ?? "Uncategorized"}`}
          className="flex-1 border-0 pb-0"
        >
          <StatusBadge status={product.is_active ? "active" : "inactive"} />
        </PageHeader>
      </div>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Pricing
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Standard cost: {formatBdt(product.standard_cost)}</p>
            <p>Selling price: {formatBdt(product.selling_price)}</p>
            <p>VAT rate: {product.vat_rate}%</p>
            <p>Unit: {product.unit ?? "pcs"}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Solar specifications
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Wattage: {product.wattage != null ? `${product.wattage} W` : "—"}</p>
            <p>Capacity: {product.capacity != null ? product.capacity : "—"}</p>
            <p>Voltage: {product.voltage != null ? `${product.voltage} V` : "—"}</p>
            <p>Current: {product.current_rating != null ? `${product.current_rating} A` : "—"}</p>
            <p>Warranty: {product.warranty_months ? `${product.warranty_months} months` : "—"}</p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Inventory control
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Reorder level: {product.reorder_level}</p>
            <p>Minimum stock: {product.minimum_stock}</p>
            <div className="flex flex-wrap gap-1 pt-1">
              {product.track_serial && <Badge variant="outline">Serial tracking</Badge>}
              {product.track_batch && <Badge variant="outline">Batch tracking</Badge>}
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Identity
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p>Brand: {product.brand ?? "—"}</p>
            <p>Model: {product.model ?? "—"}</p>
            <p>Barcode: {product.barcode ?? "—"}</p>
            <p>Tax category: {product.tax_category ?? "—"}</p>
          </CardContent>
        </Card>

        {product.description && (
          <Card className="md:col-span-2">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Description
              </CardTitle>
            </CardHeader>
            <CardContent className="text-sm text-muted-foreground">
              {product.description}
            </CardContent>
          </Card>
        )}

        {Object.keys(specs).length > 0 && (
          <Card className="md:col-span-2 lg:col-span-3">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Extended specifications
              </CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {Object.entries(specs).map(([key, value]) => (
                  <div key={key} className="rounded-md border bg-muted/30 px-3 py-2">
                    <dt className="text-xs font-medium uppercase text-muted-foreground">
                      {key.replace(/_/g, " ")}
                    </dt>
                    <dd className="mt-1 text-sm">{String(value)}</dd>
                  </div>
                ))}
              </dl>
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  );
}
