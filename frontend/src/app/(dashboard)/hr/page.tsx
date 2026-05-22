import { Users } from "lucide-react";
import { ModulePlaceholder } from "@/components/modules/module-placeholder";

export default function HrPage() {
  return (
    <ModulePlaceholder
      title="Human Resources"
      description="Employees, attendance, leave, payroll, and expense claims."
      icon={Users}
      features={[
        "Employee Directory",
        "Attendance",
        "Leave Management",
        "Payroll",
        "Expense Claims",
      ]}
    />
  );
}
