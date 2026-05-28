import api from "@/lib/api";
import type { PaginatedResponse } from "@/types/api";
import type { Product, ProductCategory } from "@/types/inventory";

/** Sales-scoped product lookup (uses quotation permissions, not inventory.products). */
export async function fetchQuotationProducts(params: {
  search?: string;
  category_id?: string | number;
  per_page?: number;
}): Promise<Product[]> {
  const { data: res } = await api.get<PaginatedResponse<Product>>("/sales/quotations/products/lookup", {
    params: {
      per_page: params.per_page ?? 100,
      search: params.search || undefined,
      category_id: params.category_id || undefined,
    },
  });
  return res.data ?? [];
}

export async function fetchQuotationProductCategories(): Promise<ProductCategory[]> {
  const { data: res } = await api.get<PaginatedResponse<ProductCategory>>(
    "/sales/quotations/products/categories"
  );
  return res.data ?? [];
}
