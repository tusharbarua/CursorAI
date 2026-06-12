export const QUOTATION_OUTCOME_ROLES = ["super-admin", "director", "sales"] as const;

export const QUOTATION_ARCHIVE_ROLES = ["super-admin"] as const;

export function normalizeRoles(roles: unknown): string[] {
  if (!roles) return [];
  if (Array.isArray(roles)) return roles.map(String);
  if (typeof roles === "object") return Object.values(roles as Record<string, unknown>).map(String);
  return [];
}

export function userCanSetQuotationOutcome(user?: { roles?: unknown } | null): boolean {
  const roles = normalizeRoles(user?.roles);
  return roles.some((role) =>
    QUOTATION_OUTCOME_ROLES.includes(role as (typeof QUOTATION_OUTCOME_ROLES)[number])
  );
}

export function userCanArchiveQuotation(user?: { roles?: unknown } | null): boolean {
  const roles = normalizeRoles(user?.roles);
  return roles.some((role) =>
    QUOTATION_ARCHIVE_ROLES.includes(role as (typeof QUOTATION_ARCHIVE_ROLES)[number])
  );
}

export function quotationSupportsOutcomeActions(status: string): boolean {
  return ["approved", "sent", "converted"].includes(status);
}
