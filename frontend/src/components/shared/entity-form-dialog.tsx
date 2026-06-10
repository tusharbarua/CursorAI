"use client";

import { useEffect, useMemo, useState } from "react";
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

const EMPTY_INITIAL_VALUES: Record<string, unknown> = {};

export type FormFieldType = "text" | "email" | "number" | "select" | "textarea" | "checkbox";

export interface FormFieldDef {
  name: string;
  label: string;
  type: FormFieldType;
  placeholder?: string;
  required?: boolean;
  options?: { value: string; label: string }[];
  colSpan?: 1 | 2;
  step?: string;
}

interface EntityFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  fields: FormFieldDef[];
  initialValues?: Record<string, unknown>;
  onSubmit: (values: Record<string, unknown>) => void;
  isSubmitting?: boolean;
  submitLabel?: string;
  dialogClassName?: string;
}

export function EntityFormDialog({
  open,
  onOpenChange,
  title,
  fields,
  initialValues,
  onSubmit,
  isSubmitting,
  submitLabel = "Save",
  dialogClassName,
}: EntityFormDialogProps) {
  const [values, setValues] = useState<Record<string, unknown>>({});
  const stableInitialValues = initialValues ?? EMPTY_INITIAL_VALUES;
  const fieldKey = useMemo(() => fields.map((field) => field.name).join("|"), [fields]);

  useEffect(() => {
    if (open) {
      const defaults: Record<string, unknown> = {};
      for (const field of fields) {
        defaults[field.name] =
          stableInitialValues[field.name] ??
          (field.type === "checkbox" ? false : field.type === "number" ? "" : "");
      }
      setValues(defaults);
    }
  }, [open, fieldKey, stableInitialValues, fields]);

  const setField = (name: string, value: unknown) => {
    setValues((prev) => ({ ...prev, [name]: value }));
  };

  const handleSubmit = () => {
    const payload: Record<string, unknown> = {};
    for (const field of fields) {
      const raw = values[field.name];
      if (field.type === "number") {
        payload[field.name] = raw === "" || raw === undefined ? undefined : Number(raw);
      } else if (field.type === "checkbox") {
        payload[field.name] = Boolean(raw);
      } else {
        payload[field.name] = raw === "" ? undefined : raw;
      }
    }
    onSubmit(payload);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className={dialogClassName ?? "max-h-[90vh] overflow-y-auto sm:max-w-lg"}>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
        </DialogHeader>
        <div className="grid grid-cols-2 gap-4 py-2">
          {fields.map((field) => (
            <div
              key={field.name}
              className={field.colSpan === 2 ? "col-span-2 space-y-2" : "space-y-2"}
            >
              {field.type === "checkbox" ? (
                <div className="flex items-center gap-2 pt-6">
                  <Checkbox
                    id={field.name}
                    checked={Boolean(values[field.name])}
                    onCheckedChange={(checked) => setField(field.name, checked === true)}
                  />
                  <Label htmlFor={field.name}>{field.label}</Label>
                </div>
              ) : (
                <>
                  <Label htmlFor={field.name}>
                    {field.label}
                    {field.required && <span className="text-destructive"> *</span>}
                  </Label>
                  {field.type === "select" ? (
                    (() => {
                      const rawValue = String(values[field.name] ?? "");
                      const options = field.options ?? [];
                      const hasOption = options.some((option) => option.value === rawValue);
                      const selectValue = hasOption ? rawValue : undefined;

                      return (
                        <Select
                          value={selectValue}
                          onValueChange={(v) => setField(field.name, v)}
                        >
                          <SelectTrigger id={field.name}>
                            <SelectValue placeholder={field.placeholder ?? "Select…"} />
                          </SelectTrigger>
                          <SelectContent>
                            {options.map((opt) => (
                              <SelectItem key={opt.value} value={opt.value}>
                                {opt.label}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      );
                    })()
                  ) : field.type === "textarea" ? (
                    <Textarea
                      id={field.name}
                      value={String(values[field.name] ?? "")}
                      onChange={(e) => setField(field.name, e.target.value)}
                      placeholder={field.placeholder}
                      rows={3}
                    />
                  ) : (
                    <Input
                      id={field.name}
                      type={field.type}
                      step={field.step}
                      value={
                        field.type === "number"
                          ? String(values[field.name] ?? "")
                          : String(values[field.name] ?? "")
                      }
                      onChange={(e) => setField(field.name, e.target.value)}
                      placeholder={field.placeholder}
                      required={field.required}
                    />
                  )}
                </>
              )}
            </div>
          ))}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button
            onClick={handleSubmit}
            disabled={isSubmitting}
            className="bg-emerald-600 hover:bg-emerald-500"
          >
            {isSubmitting ? "Saving…" : submitLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
