import api from "@/lib/api";
import type { PaginatedResponse } from "@/types/api";
import type { Product, ProductCategory } from "@/types/inventory";

export async function fetchProcurementProducts(params: {
  search?: string;
  category_id?: string | number;
  per_page?: number;
}): Promise<Product[]> {
  const { data: res } = await api.get<PaginatedResponse<Product>>(
    "/procurement/purchase-orders/products/lookup",
    {
      params: {
        per_page: params.per_page ?? 100,
        search: params.search || undefined,
        category_id: params.category_id || undefined,
      },
    }
  );
  return res.data ?? [];
}

export async function fetchProcurementProductCategories(): Promise<ProductCategory[]> {
  const { data: res } = await api.get<PaginatedResponse<ProductCategory>>(
    "/procurement/purchase-orders/products/categories"
  );
  return res.data ?? [];
}
