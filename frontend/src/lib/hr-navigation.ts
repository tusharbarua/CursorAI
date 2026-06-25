import {
  Award,
  Building2,
  CalendarCheck,
  CalendarDays,
  ClipboardList,
  Clock,
  FileText,
  LayoutDashboard,
  Receipt,
  Settings,
  UserCog,
  Users,
  Wallet,
  type LucideIcon,
} from "lucide-react";

export interface HrSubModule {
  title: string;
  description: string;
  href: string;
  icon: LucideIcon;
}

export const hrSubModules: HrSubModule[] = [
  {
    title: "HR Dashboard",
    description: "Headcount, attendance snapshot, leave queue, and payroll cost",
    href: "/hr/dashboard",
    icon: LayoutDashboard,
  },
  {
    title: "Employees",
    description: "Employee directory, profiles, and onboarding",
    href: "/hr/employees",
    icon: Users,
  },
  {
    title: "Attendance",
    description: "Daily attendance register and manual entry",
    href: "/hr/attendance",
    icon: CalendarCheck,
  },
  {
    title: "Leave Management",
    description: "Leave requests, balances, and approvals",
    href: "/hr/leave",
    icon: CalendarDays,
  },
  {
    title: "Payroll",
    description: "Payroll periods, runs, and approvals",
    href: "/hr/payroll",
    icon: Wallet,
  },
  {
    title: "Payslips",
    description: "Employee payslips and PDF download",
    href: "/hr/payslips",
    icon: Receipt,
  },
  {
    title: "Salary Structures",
    description: "Employee compensation and salary breakdown",
    href: "/hr/salary-structures",
    icon: ClipboardList,
  },
  {
    title: "Departments",
    description: "Organizational departments and hierarchy",
    href: "/hr/settings?tab=departments",
    icon: Building2,
  },
  {
    title: "Designations",
    description: "Job titles and role definitions",
    href: "/hr/settings?tab=designations",
    icon: UserCog,
  },
  {
    title: "Shifts",
    description: "Work shifts, timings, and weekly off days",
    href: "/hr/settings?tab=shifts",
    icon: Clock,
  },
  {
    title: "Performance",
    description: "Appraisal cycles and KPI tracking",
    href: "/hr/performance",
    icon: Award,
  },
  {
    title: "HR Documents",
    description: "Employee files and document repository",
    href: "/documents",
    icon: FileText,
  },
  {
    title: "HR Settings",
    description: "Departments, designations, shifts, and leave types",
    href: "/hr/settings",
    icon: Settings,
  },
];
