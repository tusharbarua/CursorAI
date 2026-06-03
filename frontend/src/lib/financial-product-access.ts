export const FINANCIAL_PRODUCT_ROLES = ["super-admin", "director", "accounts"] as const;

export function userCanViewProductCost(user?: {
  can_view_product_cost?: boolean;
  roles?: string[];
} | null): boolean {
  if (!user) return false;
  if (user.can_view_product_cost != null) return user.can_view_product_cost;
  const roles = user.roles ?? [];
  return roles.some((role) => FINANCIAL_PRODUCT_ROLES.includes(role as (typeof FINANCIAL_PRODUCT_ROLES)[number]));
}

export function userCanManageProducts(user?: {
  can_manage_products?: boolean;
  roles?: string[];
} | null): boolean {
  if (!user) return false;
  if (user.can_manage_products != null) return user.can_manage_products;
  return userCanViewProductCost(user);
}
