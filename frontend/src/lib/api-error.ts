import { isAxiosError } from "axios";
import type { ApiError } from "@/types/api";

export interface DeletedProductConflict {
  id: number;
  name: string;
  sku: string;
  brand?: string | null;
  model?: string | null;
  deleted_at?: string | null;
}

export interface ProductSkuConflictError {
  code: "DELETED_PRODUCT_EXISTS";
  message: string;
  deletedProduct: DeletedProductConflict;
  actions: string[];
  fieldErrors: Record<string, string>;
}

type ApiErrorPayload = ApiError & {
  code?: string;
  deleted_product?: DeletedProductConflict;
  actions?: string[];
};

/** Extract a human-readable message from an API or network error. */
export function getApiErrorMessage(error: unknown, fallback = "Request failed"): string {
  if (isAxiosError(error)) {
    if (!error.response) {
      return "The server could not be reached. Check your connection and try again.";
    }

    if (error.response.status === 403) {
      const data = error.response.data as ApiErrorPayload | undefined;
      return data?.message || "You do not have permission to perform this action.";
    }

    const data = error.response.data as ApiErrorPayload | undefined;

    if (data?.code === "DELETED_PRODUCT_EXISTS" && data.message) {
      return data.message;
    }

    if (data?.errors && typeof data.errors === "object") {
      const parts = Object.entries(data.errors).flatMap(([field, messages]) => {
        const list = Array.isArray(messages) ? messages : [String(messages)];
        return list.map((msg) => (field === "sku" ? msg : `${field}: ${msg}`));
      });
      if (parts.length > 0) {
        return parts.join(" · ");
      }
    }

    if (data?.message) {
      return data.message;
    }

    if (error.message) {
      return error.message;
    }
  }

  if (error instanceof Error) {
    return error.message;
  }

  return fallback;
}

/** Field-level validation errors keyed by input name. */
export function getApiFieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error)) return {};

  const data = error.response?.data as ApiErrorPayload | undefined;
  if (!data?.errors || typeof data.errors !== "object") return {};

  const out: Record<string, string> = {};
  for (const [field, messages] of Object.entries(data.errors)) {
    const list = Array.isArray(messages) ? messages : [String(messages)];
    if (list[0]) out[field] = list[0];
  }
  return out;
}

/** Optional structured meta from API error responses (e.g. link_existing guidance). */
export function getApiErrorMeta(error: unknown): Record<string, unknown> {
  if (!isAxiosError(error)) return {};
  const data = error.response?.data as { meta?: Record<string, unknown> } | undefined;
  if (!data?.meta || typeof data.meta !== "object") return {};
  return data.meta;
}

/** Parse deleted-product SKU conflict (HTTP 409). */
export function getDeletedProductSkuConflict(error: unknown): ProductSkuConflictError | null {
  if (!isAxiosError(error) || error.response?.status !== 409) {
    return null;
  }

  const data = error.response.data as ApiErrorPayload | undefined;
  if (!data || data.code !== "DELETED_PRODUCT_EXISTS" || !data.deleted_product) {
    return null;
  }

  return {
    code: "DELETED_PRODUCT_EXISTS",
    message: data.message || "A deleted product with this SKU already exists.",
    deletedProduct: data.deleted_product,
    actions: Array.isArray(data.actions) ? data.actions : ["restore", "change_sku"],
    fieldErrors: getApiFieldErrors(error),
  };
}
