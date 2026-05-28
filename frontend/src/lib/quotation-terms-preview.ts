const VALIDITY_PLACEHOLDERS = ["{{VALIDITY_DAYS}}", "{{validity_days}}"];

export function applyValidityPlaceholder(text: string, validityDays = 30): string {
  let result = text;
  for (const token of VALIDITY_PLACEHOLDERS) {
    result = result.split(token).join(String(validityDays));
  }
  return result;
}

export function previewTermsText(text: string | undefined | null, validityDays = 30): string {
  if (!text) return "";
  return applyValidityPlaceholder(text, validityDays);
}
