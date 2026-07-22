"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import {
  buildBatteryProductFormFields,
  batteryFormValuesToProductPayload,
  batteryProductToFormValues,
  BATTERY_PRODUCT_UNIT,
  isBatteryCategory,
} from "@/lib/battery-product-form";
import {
  buildCableProductFormFields,
  cableFormValuesToProductPayload,
  cableProductToFormValues,
  isCableCategory,
  suggestedCableName,
} from "@/lib/cable-product-form";
import {
  buildInverterProductFormFields,
  filterInverterFieldsByType,
  inverterFormValuesToProductPayload,
  inverterProductToFormValues,
  isInverterCategory,
} from "@/lib/inverter-product-form";
import {
  buildPanelProductFormFields,
  isPanelCategory,
  panelFormValuesToProductPayload,
  panelProductToFormValues,
} from "@/lib/solar-panel-product-form";
import {
  buildProductFormFields,
  formValuesToProductPayload,
  productToFormValues,
  type ProductFormLookups,
} from "@/lib/product-form";
import type { FormFieldDef } from "@/components/shared/entity-form-dialog";
import type { ProductSkuConflictError } from "@/lib/api-error";
import type { Product, ProductCategory } from "@/types/inventory";
import { useCanViewProductCost } from "@/hooks/use-can-action";

interface ProductFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  categories: ProductCategory[];
  initialProduct?: Product | null;
  initialValues?: Record<string, unknown>;
  onSubmit: (payload: Record<string, unknown>) => void;
  isSubmitting?: boolean;
  submitLabel?: string;
  full?: boolean;
  lookups?: Pick<ProductFormLookups, "suppliers" | "inventoryAccounts">;
  fieldErrors?: Record<string, string>;
  deletedConflict?: ProductSkuConflictError | null;
  onRestoreDeleted?: () => void;
  isRestoring?: boolean;
}

const EMPTY_INITIAL_VALUES: Record<string, unknown> = {};

function resolveFormValues(
  initialProduct: Product | null,
  initialValues: Record<string, unknown>
): Record<string, unknown> {
  if (initialProduct) {
    if (isCableCategory(initialProduct.category ?? undefined)) {
      return cableProductToFormValues(initialProduct);
    }
    if (isBatteryCategory(initialProduct.category ?? undefined)) {
      return batteryProductToFormValues(initialProduct);
    }
    if (isInverterCategory(initialProduct.category ?? undefined)) {
      return inverterProductToFormValues(initialProduct);
    }
    if (isPanelCategory(initialProduct.category ?? undefined)) {
      return panelProductToFormValues(initialProduct);
    }
    return productToFormValues(initialProduct);
  }

  return {
    unit: "pcs",
    vat_rate: 15,
    is_active: true,
    track_serial: false,
    track_batch: false,
    pricing_method: "fixed_quantity",
    cable_category: "DC",
    battery_type: "LiFePO4",
    voltage_level_type: "Low Voltage",
    inverter_type: "Ongrid",
    ...initialValues,
  };
}

function renderField(
  field: FormFieldDef,
  values: Record<string, unknown>,
  setField: (name: string, value: unknown) => void,
  fieldErrors: Record<string, string> = {}
) {
  const colSpan = field.colSpan === 2 ? "col-span-2" : "";
  const error = fieldErrors[field.name];

  if (field.type === "checkbox") {
    return (
      <div key={field.name} className={`flex items-center gap-2 ${colSpan}`}>
        <Checkbox
          id={field.name}
          checked={Boolean(values[field.name])}
          onCheckedChange={(checked) => setField(field.name, Boolean(checked))}
        />
        <Label htmlFor={field.name}>{field.label}</Label>
      </div>
    );
  }

  if (field.type === "select") {
    const rawValue = String(values[field.name] ?? "");
    const options = field.options ?? [];
    const hasOption = options.some((option) => option.value === rawValue);
    const selectValue = hasOption ? rawValue : undefined;

    return (
      <div key={field.name} className={`space-y-2 ${colSpan}`}>
        <Label htmlFor={field.name}>{field.label}</Label>
        <Select
          value={selectValue}
          onValueChange={(value) => setField(field.name, value)}
        >
          <SelectTrigger id={field.name} className={error ? "border-destructive" : undefined}>
            <SelectValue placeholder={`Select ${field.label.toLowerCase()}`} />
          </SelectTrigger>
          <SelectContent>
            {options.map((option) => (
              <SelectItem key={option.value} value={option.value}>
                {option.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {error ? <p className="text-sm text-destructive">{error}</p> : null}
      </div>
    );
  }

  if (field.type === "textarea") {
    return (
      <div key={field.name} className={`space-y-2 ${colSpan}`}>
        <Label htmlFor={field.name}>{field.label}</Label>
        <Textarea
          id={field.name}
          value={String(values[field.name] ?? "")}
          onChange={(e) => setField(field.name, e.target.value)}
          className={error ? "border-destructive" : undefined}
        />
        {error ? <p className="text-sm text-destructive">{error}</p> : null}
      </div>
    );
  }

  return (
    <div key={field.name} className={`space-y-2 ${colSpan}`}>
      <Label htmlFor={field.name}>{field.label}</Label>
      <Input
        id={field.name}
        type={field.type}
        step={field.step}
        value={String(values[field.name] ?? "")}
        onChange={(e) => setField(field.name, e.target.value)}
        className={error ? "border-destructive" : undefined}
        aria-invalid={Boolean(error)}
      />
      {error ? <p className="text-sm text-destructive">{error}</p> : null}
    </div>
  );
}

export function ProductFormDialog({
  open,
  onOpenChange,
  title,
  categories,
  initialProduct = null,
  initialValues,
  onSubmit,
  isSubmitting,
  submitLabel = "Save",
  full = false,
  lookups,
  fieldErrors = {},
  deletedConflict = null,
  onRestoreDeleted,
  isRestoring = false,
}: ProductFormDialogProps) {
  const [values, setValues] = useState<Record<string, unknown>>({});
  const initializedForOpenRef = useRef(false);
  const resolvedInitialValues = initialValues ?? EMPTY_INITIAL_VALUES;
  const canViewCost = useCanViewProductCost();
  const firstErrorField = Object.keys(fieldErrors)[0];

  const selectedCategory = useMemo(
    () => categories.find((category) => String(category.id) === String(values.category_id ?? "")),
    [categories, values.category_id]
  );
  const cableMode = isCableCategory(selectedCategory);
  const batteryMode = isBatteryCategory(selectedCategory);
  const inverterMode = isInverterCategory(selectedCategory);
  const panelMode = isPanelCategory(selectedCategory);
  const inverterType = String(values.inverter_type ?? "Ongrid");

  const fields = useMemo(() => {
    const fieldOptions = { includeCostFields: canViewCost };

    if (cableMode) {
      const cableFields = buildCableProductFormFields(fieldOptions);
      return cableFields.map((field) =>
        field.name === "category_id"
          ? {
              ...field,
              options: categories.map((category) => ({
                value: String(category.id),
                label: category.name,
              })),
            }
          : field
      );
    }

    if (batteryMode) {
      const batteryFields = buildBatteryProductFormFields(fieldOptions);
      return batteryFields.map((field) =>
        field.name === "category_id"
          ? {
              ...field,
              options: categories.map((category) => ({
                value: String(category.id),
                label: category.name,
              })),
            }
          : field
      );
    }

    if (inverterMode) {
      const inverterFields = filterInverterFieldsByType(
        buildInverterProductFormFields(fieldOptions),
        inverterType
      );
      return inverterFields.map((field) =>
        field.name === "category_id"
          ? {
              ...field,
              options: categories.map((category) => ({
                value: String(category.id),
                label: category.name,
              })),
            }
          : field
      );
    }

    if (panelMode) {
      const panelFields = buildPanelProductFormFields(fieldOptions);
      return panelFields.map((field) =>
        field.name === "category_id"
          ? {
              ...field,
              options: categories.map((category) => ({
                value: String(category.id),
                label: category.name,
              })),
            }
          : field
      );
    }

    return buildProductFormFields(
      {
        categories,
        suppliers: lookups?.suppliers ?? [],
        inventoryAccounts: lookups?.inventoryAccounts ?? [],
      },
      { full, includeCostFields: canViewCost }
    );
  }, [cableMode, batteryMode, inverterMode, panelMode, inverterType, canViewCost, categories, full, lookups?.suppliers, lookups?.inventoryAccounts]);

  useEffect(() => {
    if (!open) {
      initializedForOpenRef.current = false;
      return;
    }

    if (initializedForOpenRef.current) {
      return;
    }

    setValues(resolveFormValues(initialProduct, resolvedInitialValues));
    initializedForOpenRef.current = true;
  }, [open, initialProduct, resolvedInitialValues]);

  const setField = (name: string, value: unknown) => {
    setValues((prev) => {
      const next = { ...prev, [name]: value };

      if (name === "category_id") {
        const category = categories.find((item) => String(item.id) === String(value));
        if (isCableCategory(category)) {
          next.unit = "m";
          next.pricing_method = "per_meter";
          next.track_batch = true;
        } else if (isBatteryCategory(category)) {
          next.unit = BATTERY_PRODUCT_UNIT;
          next.pricing_method = "fixed_quantity";
          next.track_serial = true;
        } else if (isInverterCategory(category)) {
          next.unit = "pcs";
          next.pricing_method = "fixed_quantity";
          next.track_serial = true;
          next.inverter_type = next.inverter_type ?? "Ongrid";
        } else if (isPanelCategory(category)) {
          next.unit = "pcs";
          next.pricing_method = next.pricing_method ?? "fixed_quantity";
          next.track_batch = true;
        }
      }

      if (name === "inverter_type") {
        if (value === "Ongrid") {
          next.battery_input_voltage_v = "";
          next.backup_power_capacity_kw = "";
          next.hybrid_voltage_level = "";
        } else if (value === "Offgrid") {
          next.hybrid_voltage_level = "";
        } else if (value === "Hybrid" && !next.hybrid_voltage_level) {
          next.hybrid_voltage_level = "hybrid-low-voltage";
        }
      }

      if (
        cableMode &&
        (name === "cable_category" || name === "cross_section_mm2") &&
        !prev.name
      ) {
        next.name = suggestedCableName(next);
      }

      return next;
    });
  };

  useEffect(() => {
    if (!firstErrorField) return;
    const el = document.getElementById(firstErrorField);
    el?.scrollIntoView({ behavior: "smooth", block: "center" });
    if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement) {
      el.focus();
    }
  }, [firstErrorField, fieldErrors]);

  const handleSubmit = () => {
    const payload = cableMode
      ? cableFormValuesToProductPayload(values)
      : batteryMode
        ? batteryFormValuesToProductPayload(values)
        : inverterMode
          ? inverterFormValuesToProductPayload(values)
          : panelMode
            ? panelFormValuesToProductPayload(values)
            : formValuesToProductPayload(values);
    onSubmit(payload);
  };

  const cost = Number(values.standard_cost ?? 0);
  const sell = Number(values.selling_price ?? 0);
  const margin =
    canViewCost && sell > 0 ? (((sell - cost) / sell) * 100).toFixed(1) : null;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
        </DialogHeader>
        {deletedConflict ? (
          <div className="rounded-md border border-amber-300 bg-amber-50 px-3 py-3 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
            <p className="font-medium">{deletedConflict.message}</p>
            <p className="mt-1 text-muted-foreground">
              Archived: {deletedConflict.deletedProduct.name}
              {deletedConflict.deletedProduct.brand ? ` · ${deletedConflict.deletedProduct.brand}` : ""}
              {deletedConflict.deletedProduct.model ? ` / ${deletedConflict.deletedProduct.model}` : ""}
            </p>
            {onRestoreDeleted ? (
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="mt-3"
                disabled={isRestoring}
                onClick={onRestoreDeleted}
              >
                {isRestoring ? "Restoring…" : "Restore archived product"}
              </Button>
            ) : null}
          </div>
        ) : null}
        <div className="grid grid-cols-2 gap-4 py-2">
          {fields.map((field) => renderField(field, values, setField, fieldErrors))}
          {(cableMode || batteryMode || inverterMode || panelMode || values.pricing_method === "per_watt") && margin !== null && (
            <div className="col-span-2 rounded-md border bg-muted/30 px-3 py-2 text-sm">
              Margin: <strong>{margin}%</strong>
            </div>
          )}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button className="bg-emerald-600 hover:bg-emerald-500" disabled={isSubmitting || isRestoring} onClick={handleSubmit}>
            {submitLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
