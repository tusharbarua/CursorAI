import Link from "next/link";
import { PageHeader } from "@/components/shared/page-header";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { hrSubModules } from "@/lib/hr-navigation";

export default function HrPage() {
  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="Human Resources"
        description="Employees, attendance, leave, payroll, and performance management"
      />
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {hrSubModules.map((m) => (
          <Link key={m.href + m.title} href={m.href}>
            <Card className="h-full transition-colors hover:border-emerald-500/50 hover:bg-muted/30">
              <CardHeader>
                <m.icon className="mb-2 h-8 w-8 text-emerald-600" />
                <CardTitle className="text-lg">{m.title}</CardTitle>
                <CardDescription>{m.description}</CardDescription>
              </CardHeader>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  );
}
