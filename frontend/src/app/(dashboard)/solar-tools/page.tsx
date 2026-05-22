import { Sun } from "lucide-react";
import { ModulePlaceholder } from "@/components/modules/module-placeholder";

export default function SolarToolsPage() {
  return (
    <ModulePlaceholder
      title="Solar EPC Tools"
      description="PV costing, BOM, cable sizing, ROI calculator, and production estimates."
      icon={Sun}
      features={[
        "PV Costing & BOM",
        "Cable Sizing",
        "Structure Estimation",
        "ROI & Payback",
        "Warranty & AMC",
      ]}
    />
  );
}
