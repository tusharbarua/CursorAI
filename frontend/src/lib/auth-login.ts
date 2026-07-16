import type { AxiosError } from "axios";
import type { ApiSuccessResponse, AuthLoginResponse, User } from "@/types/api";

export type ParsedLoginSuccess = {
  token: string;
  user: User;
};

/**
 * Parse Laravel login payload:
 *   response.data.data.token
 *   response.data.data.user
 */
export function parseLoginSuccess(
  response: { data: ApiSuccessResponse<AuthLoginResponse> }
): ParsedLoginSuccess {
  const payload = response.data?.data;
  const token = payload?.token;
  const user = payload?.user;

  if (!token || typeof token !== "string") {
    throw new Error("Login response missing data.token");
  }
  if (!user || typeof user !== "object") {
    throw new Error("Login response missing data.user");
  }

  return { token, user };
}

export function getLoginErrorMessage(error: unknown): string {
  const axiosError = error as AxiosError<{
    message?: string;
    errors?: Record<string, string[]>;
  }>;

  if (!axiosError?.response) {
    if (
      axiosError?.code === "ERR_NETWORK" ||
      axiosError?.message?.toLowerCase().includes("network")
    ) {
      return "Network error. Check your connection and try again.";
    }
    return "Unable to reach the server. Please try again.";
  }

  const status = axiosError.response.status;
  const body = axiosError.response.data;
  const fieldError = body?.errors
    ? Object.values(body.errors).flat().find(Boolean)
    : undefined;

  switch (status) {
    case 401:
      return body?.message || fieldError || "Invalid email or password.";
    case 404:
      return "Login endpoint not found. The API URL may be misconfigured.";
    case 422:
      return fieldError || body?.message || "Please check your email and password.";
    case 403:
      return body?.message || "Account is inactive or access is denied.";
    case 500:
    case 502:
    case 503:
      return "Server error. Please try again shortly.";
    default:
      return body?.message || fieldError || "Sign in failed. Please try again.";
  }
}
