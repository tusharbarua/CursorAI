import { BarChart3 } from "lucide-react";
import { ModulePlaceholder } from "@/components/modules/module-placeholder";

export default function ReportsPage() {
  return (
    <ModulePlaceholder
      title="Reports"
      description="Cross-module analytics with PDF and Excel export."
      icon={BarChart3}
      features={[
        "Financial Reports",
        "Sales Analytics",
        "Project Reports",
        "Inventory Valuation",
        "Custom Export",
      ]}
    />
  );
}
