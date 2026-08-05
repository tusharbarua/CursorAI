/** Append a boolean as explicit FormData "1" / "0" (unchecked must still be sent). */
export function appendBooleanFormValue(
  formData: FormData,
  key: string,
  value: boolean
): void {
  formData.append(key, value ? "1" : "0");
}

/**
 * Build multipart employee create/update payload.
 * Booleans are always sent as "1"/"0" so Laravel's boolean rule accepts them.
 */
export function appendEmployeeFormFields(
  formData: FormData,
  payload: Record<string, unknown>,
  options?: { skipKeys?: string[] }
): void {
  const skip = new Set(options?.skipKeys ?? ["photo"]);

  Object.entries(payload).forEach(([key, value]) => {
    if (skip.has(key) || value === undefined || value === null) {
      return;
    }

    if (typeof value === "boolean") {
      appendBooleanFormValue(formData, key, value);
      return;
    }

    if (Array.isArray(value)) {
      value.forEach((item, index) => {
        if (item === undefined || item === null) return;
        formData.append(`${key}[${index}]`, String(item));
      });
      return;
    }

    formData.append(key, String(value));
  });
}
