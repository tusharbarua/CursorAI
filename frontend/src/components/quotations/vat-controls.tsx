"use client";

import { Label } from "@/components/ui/label";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Checkbox } from "@/components/ui/checkbox";

export interface VatFormState {
  vat_enabled?: boolean;
  vat_inclusive?: boolean;
  vat_rate?: number;
  vat_type?: string;
}

interface VatControlsProps {
  value: VatFormState;
  onChange: (patch: Partial<VatFormState>) => void;
  disabled?: boolean;
}

export function VatControls({ value, onChange, disabled }: VatControlsProps) {
  const enabled = value.vat_enabled !== false;

  return (
    <div className="space-y-4 rounded-lg border bg-muted/20 p-4">
      <p className="text-sm font-medium text-emerald-800">VAT settings</p>

      <div className="flex items-center gap-2">
        <Checkbox
          id="vat_enabled"
          checked={enabled}
          disabled={disabled}
          onCheckedChange={(checked) =>
            onChange({
              vat_enabled: checked === true,
              vat_type: checked ? "standard" : "exempt",
              vat_rate: checked ? value.vat_rate ?? 15 : 0,
            })
          }
        />
        <Label htmlFor="vat_enabled">Apply VAT to this quotation</Label>
      </div>

      {enabled && (
        <>
          <div className="flex items-center gap-2">
            <Checkbox
              id="vat_inclusive"
              checked={value.vat_inclusive ?? false}
              disabled={disabled}
              onCheckedChange={(checked) => onChange({ vat_inclusive: checked === true })}
            />
            <Label htmlFor="vat_inclusive">Prices are VAT inclusive</Label>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label>VAT type</Label>
              <Select
                value={value.vat_type ?? "standard"}
                disabled={disabled}
                onValueChange={(v) =>
                  onChange({
                    vat_type: v,
                    vat_rate: v === "zero" || v === "exempt" ? 0 : value.vat_rate ?? 15,
                    vat_enabled: v !== "exempt",
                  })
                }
              >
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="standard">Standard VAT</SelectItem>
                  <SelectItem value="reduced">Reduced rate</SelectItem>
                  <SelectItem value="zero">Zero-rated (0%)</SelectItem>
                  <SelectItem value="exempt">No VAT / Exempt</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-2">
              <Label>Default VAT % (per-line override available)</Label>
              <Input
                type="number"
                min={0}
                max={100}
                step={0.01}
                disabled={disabled || value.vat_type === "zero" || value.vat_type === "exempt"}
                value={value.vat_rate ?? 15}
                onChange={(e) => onChange({ vat_rate: parseFloat(e.target.value) || 0 })}
              />
            </div>
          </div>
        </>
      )}
    </div>
  );
}
