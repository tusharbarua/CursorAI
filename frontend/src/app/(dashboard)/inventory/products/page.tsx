"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { toast } from "sonner";
import { PermissionGate } from "@/components/auth/permission-gate";
import {
  EntityFormDialog,
  type FormFieldDef,
} from "@/components/shared/entity-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { StatusBadge } from "@/components/shared/status-badge";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { formatBdt } from "@/lib/format";
import type { PaginatedResponse } from "@/types/api";
import type { CreateProductPayload, Product, ProductCategory } from "@/types/inventory";

function buildProductFields(categories: ProductCategory[]): FormFieldDef[] {
  return [
    { name: "name", label: "Product name", type: "text", required: true, colSpan: 2 },
    { name: "sku", label: "SKU", type: "text" },
    {
      name: "category_id",
      label: "Category",
      type: "select",
      options: categories.map((c) => ({ value: String(c.id), label: c.name })),
    },
    { name: "brand", label: "Brand", type: "text" },
    { name: "model", label: "Model", type: "text" },
    { name: "unit", label: "Unit", type: "text", placeholder: "pcs, kW, m" },
    { name: "standard_cost", label: "Standard cost", type: "number", step: "0.01" },
    { name: "selling_price", label: "Selling price", type: "number", step: "0.01" },
    { name: "vat_rate", label: "VAT rate (%)", type: "number", step: "0.01" },
    { name: "wattage", label: "Wattage (W)", type: "number", step: "0.01" },
    { name: "capacity", label: "Capacity (kWh/kW)", type: "number", step: "0.01" },
    { name: "voltage", label: "Voltage (V)", type: "number", step: "0.01" },
    { name: "current_rating", label: "Current (A)", type: "number", step: "0.01" },
    { name: "warranty_months", label: "Warranty (months)", type: "number" },
    { name: "reorder_level", label: "Reorder level", type: "number", step: "0.01" },
    { name: "minimum_stock", label: "Minimum stock", type: "number", step: "0.01" },
    { name: "track_serial", label: "Track serial numbers", type: "checkbox" },
    { name: "track_batch", label: "Track batches", type: "checkbox" },
    { name: "is_active", label: "Active", type: "checkbox" },
    { name: "description", label: "Description", type: "textarea", colSpan: 2 },
  ];
}

export default function ProductsPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState("all");
  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);

  const { data: categories } = useQuery({
    queryKey: ["product-categories"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<ProductCategory>>(
        "/inventory/product-categories",
        { params: { per_page: 100 } }
      );
      return res.data;
    },
  });

  const { data, isLoading } = useQuery({
    queryKey: ["products", search, categoryId, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Product>>(
        "/inventory/products",
        {
          params: {
            search: search || undefined,
            category_id: categoryId === "all" ? undefined : categoryId,
            page,
            per_page: 25,
          },
        }
      );
      return res;
    },
  });

  const createMutation = useMutation({
    mutationFn: async (payload: Record<string, unknown>) => {
      const body = {
        ...payload,
        category_id: payload.category_id ? Number(payload.category_id) : undefined,
      };
      await api.post("/inventory/products", body);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["products"] });
      toast.success("Product created");
      setDialogOpen(false);
    },
    onError: () => toast.error("Failed to create product"),
  });

  const productFields = buildProductFields(categories ?? []);

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Products"
        description="Solar panels, inverters, batteries, and EPC materials"
      >
        <PermissionGate action={ACTION_PERMISSIONS.inventory.productCreate}>
          <Button
            onClick={() => setDialogOpen(true)}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            <Plus className="mr-2 h-4 w-4" />
            New product
          </Button>
        </PermissionGate>
      </PageHeader>

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search SKU, name, brand…"
        />
        <Select
          value={categoryId}
          onValueChange={(v) => {
            setCategoryId(v);
            setPage(1);
          }}
        >
          <SelectTrigger className="w-[200px]">
            <SelectValue placeholder="Category" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All categories</SelectItem>
            {categories?.map((cat) => (
              <SelectItem key={cat.id} value={String(cat.id)}>
                {cat.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>SKU</TableHead>
              <TableHead>Name</TableHead>
              <TableHead>Category</TableHead>
              <TableHead>Brand / Model</TableHead>
              <TableHead className="text-right">Cost</TableHead>
              <TableHead className="text-right">Price</TableHead>
              <TableHead>Solar specs</TableHead>
              <TableHead>Status</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  Loading products…
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !data?.data?.length && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  No products found
                </TableCell>
              </TableRow>
            )}
            {data?.data?.map((product) => (
              <TableRow key={product.id} className="hover:bg-muted/50">
                <TableCell className="font-mono text-sm">
                  <Link
                    href={`/inventory/products/${product.id}`}
                    className="text-emerald-700 hover:underline dark:text-emerald-400"
                  >
                    {product.sku ?? "—"}
                  </Link>
                </TableCell>
                <TableCell className="font-medium">
                  <Link href={`/inventory/products/${product.id}`}>{product.name}</Link>
                </TableCell>
                <TableCell>{product.category?.name ?? "—"}</TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {[product.brand, product.model].filter(Boolean).join(" / ") || "—"}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(product.standard_cost)}
                </TableCell>
                <TableCell className="text-right tabular-nums">
                  {formatBdt(product.selling_price)}
                </TableCell>
                <TableCell className="text-xs text-muted-foreground">
                  {product.wattage ? `${product.wattage}W` : ""}
                  {product.capacity ? ` · ${product.capacity} cap` : ""}
                  {!product.wattage && !product.capacity && "—"}
                </TableCell>
                <TableCell>
                  <StatusBadge status={product.is_active ? "active" : "inactive"} />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        <PaginationBar meta={data?.meta} page={page} onPageChange={setPage} />
      </div>

      <PermissionGate action={ACTION_PERMISSIONS.inventory.productCreate}>
        <EntityFormDialog
          open={dialogOpen}
          onOpenChange={setDialogOpen}
          title="New product"
          fields={productFields}
          initialValues={{
            unit: "pcs",
            vat_rate: 15,
            is_active: true,
            track_serial: false,
            track_batch: false,
          }}
          onSubmit={createMutation.mutate}
          isSubmitting={createMutation.isPending}
          submitLabel="Create"
        />
      </PermissionGate>
    </div>
  );
}
