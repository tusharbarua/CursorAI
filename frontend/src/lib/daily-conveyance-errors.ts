export function conveyanceLoadErrorMessage(error: unknown): string {
  const response = (error as { response?: { status?: number; data?: { code?: string; message?: string } } })
    ?.response;
  const status = response?.status;
  const code = response?.data?.code;

  if (!response) {
    return "Could not reach the server. Check your connection and try again.";
  }

  if (status === 401) {
    return "Your session has expired. Sign in again to open your conveyance report.";
  }

  if (code === "MUST_CHANGE_PASSWORD") {
    return "Change your password before opening the conveyance report.";
  }

  if (status === 403) {
    return "Your account is not allowed to open a conveyance report. An active employee record linked to this login is required.";
  }

  if (status === 404) {
    return "This conveyance report could not be found.";
  }

  if (status === 422) {
    return response?.data?.message || "This conveyance period cannot be opened.";
  }

  if (typeof status === "number" && status >= 500) {
    return "The conveyance report could not be loaded because of a server error. Try again shortly.";
  }

  return "Could not load daily conveyance report.";
}
