import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

interface BdtCurrencyFieldProps {
  id?: string;
  label?: string;
  className?: string;
}

export function BdtCurrencyField({
  id = "currency",
  label = "Currency",
  className,
}: BdtCurrencyFieldProps) {
  return (
    <div className={className}>
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} value="BDT" disabled className="mt-1 bg-muted" />
      <p className="mt-1 text-xs text-muted-foreground">
        Accounting documents are BDT-only. Multi-currency posting is deferred.
      </p>
    </div>
  );
}
