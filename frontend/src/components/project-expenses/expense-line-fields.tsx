"use client";

import { Plus, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { LineReceiptUpload } from "@/components/project-expenses/line-receipt-upload";
import { addLineLabel } from "@/types/project-expenses";
import type { ExpenseLineInput, ExpenseType } from "@/types/project-expenses";

export function ExpenseLineFields({
  expenseType,
  lines,
  onChange,
}: {
  expenseType: ExpenseType;
  lines: ExpenseLineInput[];
  onChange: (lines: ExpenseLineInput[]) => void;
}) {
  const isManpower = expenseType === "manpower";

  const updateLine = (index: number, patch: Partial<ExpenseLineInput>) => {
    onChange(lines.map((line, i) => (i === index ? { ...line, ...patch } : line)));
  };

  const addLine = () => {
    onChange([...lines, { description: "", amount: 0, ...(isManpower ? { person_name: "" } : {}) }]);
  };

  const removeLine = (index: number) => {
    if (lines.length <= 1) return;
    onChange(lines.filter((_, i) => i !== index));
  };

  return (
    <div className="space-y-4">
      {lines.map((line, index) => (
        <div
          key={index}
          className="space-y-3 rounded-lg border bg-muted/20 p-3"
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-muted-foreground">SN {index + 1}</span>
            {lines.length > 1 && (
              <Button type="button" variant="ghost" size="icon" className="h-8 w-8" onClick={() => removeLine(index)}>
                <Trash2 className="h-4 w-4 text-destructive" />
              </Button>
            )}
          </div>
          {isManpower && (
            <div className="space-y-1">
              <Label>Person Name</Label>
              <Input
                value={line.person_name ?? ""}
                onChange={(e) => updateLine(index, { person_name: e.target.value })}
                placeholder="Worker name"
                className="h-11"
              />
            </div>
          )}
          <div className="space-y-1">
            <Label>{isManpower ? "Description / Work Details" : "Description"}</Label>
            <Input
              value={line.description}
              onChange={(e) => updateLine(index, { description: e.target.value })}
              placeholder="Details"
              className="h-11"
            />
          </div>
          <div className="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
            <div className="space-y-1">
              <Label>BDT</Label>
              <Input
                type="number"
                inputMode="decimal"
                min={0}
                step="0.01"
                value={line.amount || ""}
                onChange={(e) => updateLine(index, { amount: parseFloat(e.target.value) || 0 })}
                placeholder="0.00"
                className="h-11 tabular-nums"
              />
            </div>
            <LineReceiptUpload
              id={`line-receipt-${index}`}
              file={line.receipt}
              onChange={(receipt) => updateLine(index, { receipt })}
            />
          </div>
        </div>
      ))}
      <Button type="button" variant="outline" className="h-11 w-full" onClick={addLine}>
        <Plus className="mr-2 h-4 w-4" />
        {addLineLabel(expenseType)}
      </Button>
    </div>
  );
}
