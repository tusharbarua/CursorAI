"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useCallback, useRef, useState } from "react";
import { Package, Plus, Search, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { ProductFormDialog } from "@/components/inventory/product-form-dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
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
import {
  getApiErrorMessage,
  getApiFieldErrors,
  getDeletedProductSkuConflict,
  type ProductSkuConflictError,
} from "@/lib/api-error";
import { formatBdt } from "@/lib/format";
import {
  fetchProcurementProductCategories,
  fetchProcurementProducts,
} from "@/lib/procurement-products-api";
import type { Product, ProductCategory } from "@/types/inventory";
import type { PurchaseOrderLine } from "@/types/procurement";

function emptyLine(): PurchaseOrderLine {
  return {
    description: "",
    quantity: 1,
    unit: "pcs",
    unit_price: 0,
    product_id: null,
  };
}

function lineFromProduct(product: Product): PurchaseOrderLine {
  return {
    product_id: product.id,
    description: product.name,
    quantity: 1,
    unit: product.unit || "pcs",
    unit_price: 0,
    product: product,
  };
}

function lineTotal(line: PurchaseOrderLine): number {
  return Math.round((line.quantity ?? 0) * (line.unit_price ?? 0) * 100) / 100;
}

interface PoLineBuilderProps {
  lines: PurchaseOrderLine[];
  onChange: (lines: PurchaseOrderLine[]) => void;
  disabled?: boolean;
  canCreateProduct?: boolean;
}

export function PoLineBuilder({
  lines,
  onChange,
  disabled = false,
  canCreateProduct = true,
}: PoLineBuilderProps) {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState("all");
  const [pickerOpen, setPickerOpen] = useState(false);
  const [productDialogOpen, setProductDialogOpen] = useState(false);
  const [productFieldErrors, setProductFieldErrors] = useState<Record<string, string>>({});
  const [productDeletedConflict, setProductDeletedConflict] =
    useState<ProductSkuConflictError | null>(null);
  const pickerRef = useRef<HTMLDivElement>(null);

  const { data: categories = [] } = useQuery({
    queryKey: ["procurement-product-categories"],
    queryFn: fetchProcurementProductCategories,
  });

  const { data: products = [], isFetching } = useQuery({
    queryKey: ["procurement-products", search, categoryId],
    queryFn: () =>
      fetchProcurementProducts({
        search,
        category_id: categoryId === "all" ? undefined : categoryId,
        per_page: 50,
      }),
    enabled: pickerOpen,
  });

  const createProductMutation = useMutation({
    mutationFn: async (body: Record<string, unknown>) => {
      const { data: res } = await api.post<{ data: Product }>("/inventory/products", body);
      return res.data;
    },
    onSuccess: (product) => {
      queryClient.invalidateQueries({ queryKey: ["procurement-products"] });
      queryClient.invalidateQueries({ queryKey: ["products"] });
      onChange([...lines, lineFromProduct(product)]);
      setProductFieldErrors({});
      setProductDeletedConflict(null);
      setProductDialogOpen(false);
      toast.success("Product created and added to PO");
    },
    onError: (error) => {
      const conflict = getDeletedProductSkuConflict(error);
      setProductDeletedConflict(conflict);
      setProductFieldErrors(conflict?.fieldErrors ?? getApiFieldErrors(error));
      toast.error(getApiErrorMessage(error, "Failed to create product"));
    },
  });

  const restoreProductMutation = useMutation({
    mutationFn: async (productId: number) => {
      const { data: res } = await api.post<{ data: Product }>(
        `/inventory/products/${productId}/restore`
      );
      return res.data;
    },
    onSuccess: (product) => {
      queryClient.invalidateQueries({ queryKey: ["procurement-products"] });
      queryClient.invalidateQueries({ queryKey: ["products"] });
      onChange([...lines, lineFromProduct(product)]);
      setProductDeletedConflict(null);
      setProductFieldErrors({});
      setProductDialogOpen(false);
      toast.success("Product restored and added to PO");
    },
    onError: (error) => toast.error(getApiErrorMessage(error, "Failed to restore product")),
  });

  const addLine = () => onChange([...lines, emptyLine()]);

  const updateLine = (index: number, patch: Partial<PurchaseOrderLine>) => {
    onChange(lines.map((line, i) => (i === index ? { ...line, ...patch } : line)));
  };

  const removeLine = (index: number) => {
    onChange(lines.filter((_, i) => i !== index));
  };

  const addProduct = useCallback(
    (product: Product) => {
      onChange([...lines, lineFromProduct(product)]);
      setPickerOpen(false);
      setSearch("");
    },
    [lines, onChange]
  );

  const grandTotal = lines.reduce((sum, line) => sum + lineTotal(line), 0);

  return (
    <div className="space-y-4">
      {!disabled && (
        <div className="flex flex-wrap items-end gap-3">
          <div className="relative min-w-[280px] flex-1" ref={pickerRef}>
            <Label className="mb-2 block">Add from inventory</Label>
            <div className="flex gap-2">
              <Button
                type="button"
                variant="outline"
                className="flex-1 justify-start"
                onClick={() => setPickerOpen((open) => !open)}
              >
                <Search className="mr-2 h-4 w-4 text-muted-foreground" />
                Search products…
              </Button>
              {canCreateProduct && (
                <Button type="button" variant="outline" onClick={() => setProductDialogOpen(true)}>
                  <Plus className="mr-2 h-4 w-4" />
                  Create new product
                </Button>
              )}
            </div>
            {pickerOpen && (
              <div className="absolute z-20 mt-2 w-full rounded-lg border bg-background p-3 shadow-lg">
                <div className="mb-2 flex gap-2">
                  <Input
                    placeholder="Search SKU or name…"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    autoFocus
                  />
                  <Select value={categoryId} onValueChange={setCategoryId}>
                    <SelectTrigger className="w-[140px]">
                      <SelectValue placeholder="Category" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="all">All categories</SelectItem>
                      {categories.map((c: ProductCategory) => (
                        <SelectItem key={c.id} value={String(c.id)}>
                          {c.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div className="max-h-56 overflow-y-auto">
                  {isFetching && <p className="p-2 text-sm text-muted-foreground">Loading…</p>}
                  {!isFetching && products.length === 0 && (
                    <p className="p-2 text-sm text-muted-foreground">No products found.</p>
                  )}
                  {products.map((product) => (
                    <button
                      key={product.id}
                      type="button"
                      className="flex w-full items-start gap-2 rounded-md px-2 py-2 text-left hover:bg-muted"
                      onMouseDown={(e) => e.preventDefault()}
                      onClick={() => addProduct(product)}
                    >
                      <Package className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                      <div>
                        <div className="font-medium">{product.name}</div>
                        <div className="text-xs text-muted-foreground">
                          {product.sku ?? "No SKU"}
                          {product.category?.name ? ` · ${product.category.name}` : ""}
                        </div>
                      </div>
                    </button>
                  ))}
                </div>
              </div>
            )}
          </div>
          <Button type="button" variant="outline" onClick={addLine}>
            <Plus className="mr-2 h-4 w-4" />
            Add blank line
          </Button>
        </div>
      )}

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12">SN</TableHead>
              <TableHead className="w-28">SKU</TableHead>
              <TableHead>Product name</TableHead>
              <TableHead className="w-24 text-right">Qty</TableHead>
              <TableHead className="w-32 text-right">Unit price</TableHead>
              <TableHead className="w-32 text-right">Total price</TableHead>
              {!disabled && <TableHead className="w-12" />}
            </TableRow>
          </TableHeader>
          <TableBody>
            {lines.length === 0 ? (
              <TableRow>
                <TableCell colSpan={disabled ? 6 : 7} className="py-8 text-center text-muted-foreground">
                  Add products or blank lines to build this purchase order.
                </TableCell>
              </TableRow>
            ) : (
              lines.map((line, index) => {
                const product = line.product as Product | undefined;
                const sku = product?.sku ?? (line as PurchaseOrderLine & { product?: Product }).product?.sku;
                const name = product?.name ?? line.description;

                return (
                  <TableRow key={line.id ?? index}>
                    <TableCell className="tabular-nums">{index + 1}</TableCell>
                    <TableCell className="font-mono text-xs">{sku ?? "—"}</TableCell>
                    <TableCell>
                      {disabled ? (
                        name
                      ) : (
                        <Input
                          value={line.description}
                          onChange={(e) => updateLine(index, { description: e.target.value })}
                          placeholder="Product name"
                        />
                      )}
                    </TableCell>
                    <TableCell className="text-right">
                      {disabled ? (
                        line.quantity
                      ) : (
                        <Input
                          type="number"
                          min={0}
                          step="0.01"
                          className="text-right"
                          value={line.quantity}
                          onChange={(e) =>
                            updateLine(index, { quantity: Number(e.target.value) || 0 })
                          }
                        />
                      )}
                    </TableCell>
                    <TableCell className="text-right">
                      {disabled ? (
                        formatBdt(line.unit_price)
                      ) : (
                        <Input
                          type="number"
                          min={0}
                          step="0.01"
                          className="text-right"
                          value={line.unit_price}
                          onChange={(e) =>
                            updateLine(index, { unit_price: Number(e.target.value) || 0 })
                          }
                        />
                      )}
                    </TableCell>
                    <TableCell className="text-right font-medium tabular-nums">
                      {formatBdt(line.line_total ?? lineTotal(line))}
                    </TableCell>
                    {!disabled && (
                      <TableCell>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          onClick={() => removeLine(index)}
                        >
                          <Trash2 className="h-4 w-4 text-red-600" />
                        </Button>
                      </TableCell>
                    )}
                  </TableRow>
                );
              })
            )}
          </TableBody>
        </Table>
      </div>

      <div className="flex justify-end">
        <div className="rounded-lg border bg-muted/30 px-6 py-3 text-right">
          <span className="text-sm text-muted-foreground">Grand total</span>
          <div className="text-xl font-semibold tabular-nums">{formatBdt(grandTotal)}</div>
        </div>
      </div>

      <ProductFormDialog
        open={productDialogOpen}
        onOpenChange={(open) => {
          setProductDialogOpen(open);
          if (!open) {
            setProductFieldErrors({});
            setProductDeletedConflict(null);
          }
        }}
        title="Create new product"
        categories={categories}
        onSubmit={(values) => createProductMutation.mutate(values)}
        isSubmitting={createProductMutation.isPending}
        submitLabel="Create product"
        fieldErrors={productFieldErrors}
        deletedConflict={productDeletedConflict}
        onRestoreDeleted={
          productDeletedConflict
            ? () => restoreProductMutation.mutate(productDeletedConflict.deletedProduct.id)
            : undefined
        }
        isRestoring={restoreProductMutation.isPending}
      />
    </div>
  );
}
