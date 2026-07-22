import { describe, expect, it } from "vitest";
import axios from "axios";
import {
  getApiErrorMessage,
  getApiFieldErrors,
  getDeletedProductSkuConflict,
} from "@/lib/api-error";

describe("product API error helpers", () => {
  it("parses deleted product SKU conflict payloads", () => {
    const err = new axios.AxiosError("Conflict");
    err.response = {
      status: 409,
      data: {
        message:
          "A deleted product with SKU INV-SOLIS-16KW-HYB already exists. Restore the deleted product or use a different SKU.",
        code: "DELETED_PRODUCT_EXISTS",
        deleted_product: {
          id: 123,
          name: "Solis 16 kW Hybrid Inverter",
          sku: "INV-SOLIS-16KW-HYB",
          brand: "Solis",
          model: "S16",
        },
        actions: ["restore", "change_sku"],
        errors: {
          sku: [
            "A deleted product with SKU INV-SOLIS-16KW-HYB already exists. Restore the deleted product or use a different SKU.",
          ],
        },
      },
      statusText: "Conflict",
      headers: {},
      config: {} as never,
    };

    const conflict = getDeletedProductSkuConflict(err);
    expect(conflict).not.toBeNull();
    expect(conflict?.code).toBe("DELETED_PRODUCT_EXISTS");
    expect(conflict?.deletedProduct.id).toBe(123);
    expect(conflict?.actions).toContain("restore");
    expect(getApiErrorMessage(err)).toContain("INV-SOLIS-16KW-HYB");
    expect(getApiFieldErrors(err).sku).toContain("INV-SOLIS-16KW-HYB");
  });

  it("keeps network errors distinct from validation errors", () => {
    const err = new axios.AxiosError("Network Error");
    err.response = undefined;
    expect(getApiErrorMessage(err)).toContain("could not be reached");
  });

  it("returns field map for 422 validation responses", () => {
    const err = new axios.AxiosError("Validation");
    err.response = {
      status: 422,
      data: {
        message: "The product could not be created because some information is invalid.",
        errors: {
          sku: ["An active product already uses SKU ABC."],
          name: ["Product name is required."],
        },
      },
      statusText: "Unprocessable Entity",
      headers: {},
      config: {} as never,
    };

    expect(getApiFieldErrors(err)).toEqual({
      sku: "An active product already uses SKU ABC.",
      name: "Product name is required.",
    });
    expect(getApiErrorMessage(err)).toContain("An active product already uses SKU ABC.");
  });
});
