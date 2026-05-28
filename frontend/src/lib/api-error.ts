import { isAxiosError } from "axios";
import type { ApiError } from "@/types/api";

/** Extract a human-readable message from an API or network error. */
export function getApiErrorMessage(error: unknown, fallback = "Request failed"): string {
  if (isAxiosError(error)) {
    const data = error.response?.data as ApiError | undefined;

    if (data?.errors && typeof data.errors === "object") {
      const parts = Object.entries(data.errors).flatMap(([field, messages]) => {
        const list = Array.isArray(messages) ? messages : [String(messages)];
        return list.map((msg) => `${field}: ${msg}`);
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

  const data = error.response?.data as ApiError | undefined;
  if (!data?.errors || typeof data.errors !== "object") return {};

  const out: Record<string, string> = {};
  for (const [field, messages] of Object.entries(data.errors)) {
    const list = Array.isArray(messages) ? messages : [String(messages)];
    if (list[0]) out[field] = list[0];
  }
  return out;
}
