export const DEFAULT_QUOTATION_VALIDITY_DAYS = 30;

export function resolveDefaultValidityDays(
  configuredDays?: number | null
): number {
  if (
    configuredDays != null &&
    Number.isFinite(configuredDays) &&
    configuredDays > 0 &&
    configuredDays <= 365
  ) {
    return configuredDays;
  }

  return DEFAULT_QUOTATION_VALIDITY_DAYS;
}
