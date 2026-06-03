"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { AlertTriangle, ArrowLeftRight, Package, Warehouse } from "lucide-react";
import { PageHeader } from "@/components/shared/page-header";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { useCanViewProductCost } from "@/hooks/use-can-action";
import { formatBdt } from "@/lib/format";
import type { ApiSuccessResponse } from "@/types/api";
import type { LowStockItem, WarehouseSummaryReport } from "@/types/inventory";

const modules = [
  {
    title: "Warehouses",
    description: "Multi-site storage locations and managers",
    href: "/inventory/warehouses",
    icon: Warehouse,
  },
  {
    title: "Products",
    description: "Solar panels, inverters, batteries, and accessories",
    href: "/inventory/products",
    icon: Package,
  },
  {
    title: "Stock movements",
    description: "Stock in/out, adjustments, opening balance, damage",
    href: "/inventory/stock",
    icon: ArrowLeftRight,
  },
];

export default function InventoryPage() {
  const canViewCost = useCanViewProductCost();
  const { data: summary, isLoading: summaryLoading } = useQuery({
    queryKey: ["inventory-warehouse-summary"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<WarehouseSummaryReport>>(
        "/inventory/reports/warehouse-summary"
      );
      return res.data;
    },
  });

  const { data: lowStock, isLoading: lowStockLoading } = useQuery({
    queryKey: ["inventory-low-stock"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<LowStockItem[]>>(
        "/inventory/reports/low-stock"
      );
      return res.data;
    },
  });

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Inventory"
        description={
          canViewCost
            ? "Multi-warehouse stock, solar products, serial tracking, and valuations"
            : "Multi-warehouse stock, solar products, and serial tracking"
        }
      />

      <div className={`grid gap-4 ${canViewCost ? "md:grid-cols-3" : "md:grid-cols-2"}`}>
        {canViewCost && (
          <Card className="border-emerald-200/60 bg-emerald-50/30 dark:border-emerald-900 dark:bg-emerald-950/20">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">
                Total inventory value
              </CardTitle>
            </CardHeader>
            <CardContent>
              {summaryLoading ? (
                <Skeleton className="h-8 w-32" />
              ) : (
                <p className="text-2xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">
                  {formatBdt(summary?.grand_total_value ?? 0)}
                </p>
              )}
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Warehouses
            </CardTitle>
          </CardHeader>
          <CardContent>
            {summaryLoading ? (
              <Skeleton className="h-8 w-16" />
            ) : (
              <p className="text-2xl font-semibold">{summary?.warehouses?.length ?? 0}</p>
            )}
          </CardContent>
        </Card>
        <Card className="border-amber-200/60 bg-amber-50/30 dark:border-amber-900 dark:bg-amber-950/20">
          <CardHeader className="pb-2">
            <CardTitle className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
              <AlertTriangle className="h-4 w-4 text-amber-600" />
              Low stock items
            </CardTitle>
          </CardHeader>
          <CardContent>
            {lowStockLoading ? (
              <Skeleton className="h-8 w-16" />
            ) : (
              <p className="text-2xl font-semibold text-amber-700 dark:text-amber-400">
                {lowStock?.length ?? 0}
              </p>
            )}
          </CardContent>
        </Card>
      </div>

      <div className="grid gap-4 md:grid-cols-3">
        {modules.map((m) => (
          <Link key={m.href} href={m.href}>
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

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Warehouse summary</CardTitle>
          </CardHeader>
          <CardContent className="p-0">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Warehouse</TableHead>
                  <TableHead className="text-right">Products</TableHead>
                  <TableHead className="text-right">Qty</TableHead>
                  {canViewCost && <TableHead className="text-right">Value</TableHead>}
                </TableRow>
              </TableHeader>
              <TableBody>
                {summaryLoading && (
                  <TableRow>
                    <TableCell colSpan={canViewCost ? 4 : 3} className="text-center text-muted-foreground">
                      Loading…
                    </TableCell>
                  </TableRow>
                )}
                {!summaryLoading && !summary?.warehouses?.length && (
                  <TableRow>
                    <TableCell colSpan={canViewCost ? 4 : 3} className="text-center text-muted-foreground">
                      No stock data
                    </TableCell>
                  </TableRow>
                )}
                {summary?.warehouses?.map((wh) => (
                  <TableRow key={wh.warehouse_id}>
                    <TableCell>
                      <span className="font-mono text-xs text-muted-foreground">
                        {wh.warehouse_code}
                      </span>
                      <div className="font-medium">{wh.warehouse_name}</div>
                    </TableCell>
                    <TableCell className="text-right">{wh.product_count}</TableCell>
                    <TableCell className="text-right tabular-nums">{wh.total_quantity}</TableCell>
                    {canViewCost && (
                      <TableCell className="text-right tabular-nums">
                        {formatBdt(wh.total_value ?? 0)}
                      </TableCell>
                    )}
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">Low stock alerts</CardTitle>
          </CardHeader>
          <CardContent className="p-0">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Product</TableHead>
                  <TableHead>Warehouse</TableHead>
                  <TableHead className="text-right">Available</TableHead>
                  <TableHead className="text-right">Reorder</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {lowStockLoading && (
                  <TableRow>
                    <TableCell colSpan={4} className="text-center text-muted-foreground">
                      Loading…
                    </TableCell>
                  </TableRow>
                )}
                {!lowStockLoading && !lowStock?.length && (
                  <TableRow>
                    <TableCell colSpan={4} className="text-center text-muted-foreground">
                      All stock levels OK
                    </TableCell>
                  </TableRow>
                )}
                {lowStock?.slice(0, 10).map((item) => (
                  <TableRow key={`${item.warehouse_id}-${item.product_id}`}>
                    <TableCell>
                      <div className="font-medium">{item.product_name}</div>
                      <div className="font-mono text-xs text-muted-foreground">{item.sku}</div>
                    </TableCell>
                    <TableCell>{item.warehouse_name}</TableCell>
                    <TableCell className="text-right">
                      <Badge variant="outline" className="border-amber-300 text-amber-700">
                        {item.quantity_available}
                      </Badge>
                    </TableCell>
                    <TableCell className="text-right tabular-nums">{item.reorder_level}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
