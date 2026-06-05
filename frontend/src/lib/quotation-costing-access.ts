export const QUOTATION_COSTING_ROLES = ["super-admin", "director"] as const;

export function userCanViewQuotationCosting(user?: {
  can_view_quotation_costing?: boolean;
  roles?: string[];
} | null): boolean {
  if (!user) return false;
  if (user.can_view_quotation_costing != null) return user.can_view_quotation_costing;
  const roles = user.roles ?? [];
  return roles.some((role) => QUOTATION_COSTING_ROLES.includes(role as (typeof QUOTATION_COSTING_ROLES)[number]));
}
