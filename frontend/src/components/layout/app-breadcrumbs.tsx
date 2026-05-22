"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from "@/components/ui/breadcrumb";
import { getNavItemByHref, mainNavItems } from "@/lib/navigation";

function formatSegment(segment: string): string {
  return segment
    .split("-")
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(" ");
}

export function AppBreadcrumbs() {
  const pathname = usePathname();
  const segments = pathname.split("/").filter(Boolean);

  if (pathname === "/") {
    const dashboard = getNavItemByHref("/");
    return (
      <Breadcrumb>
        <BreadcrumbList>
          <BreadcrumbItem>
            <BreadcrumbPage>{dashboard?.title ?? "Dashboard"}</BreadcrumbPage>
          </BreadcrumbItem>
        </BreadcrumbList>
      </Breadcrumb>
    );
  }

  const moduleHref = `/${segments[0]}`;
  const moduleItem =
    getNavItemByHref(moduleHref) ??
    mainNavItems.find((item) => item.href === moduleHref);

  return (
    <Breadcrumb>
      <BreadcrumbList>
        <BreadcrumbItem>
          <BreadcrumbLink asChild>
            <Link href="/">Dashboard</Link>
          </BreadcrumbLink>
        </BreadcrumbItem>
        <BreadcrumbSeparator />
        {moduleItem ? (
          <BreadcrumbItem>
            {segments.length === 1 ? (
              <BreadcrumbPage>{moduleItem.title}</BreadcrumbPage>
            ) : (
              <BreadcrumbLink asChild>
                <Link href={moduleItem.href}>{moduleItem.title}</Link>
              </BreadcrumbLink>
            )}
          </BreadcrumbItem>
        ) : (
          <BreadcrumbItem>
            <BreadcrumbPage>{formatSegment(segments[0])}</BreadcrumbPage>
          </BreadcrumbItem>
        )}
        {segments.slice(1).map((segment, index) => {
          const isLast = index === segments.slice(1).length - 1;
          const label = formatSegment(segment);
          return (
            <span key={segment} className="contents">
              <BreadcrumbSeparator />
              <BreadcrumbItem>
                {isLast ? (
                  <BreadcrumbPage>{label}</BreadcrumbPage>
                ) : (
                  <BreadcrumbPage>{label}</BreadcrumbPage>
                )}
              </BreadcrumbItem>
            </span>
          );
        })}
      </BreadcrumbList>
    </Breadcrumb>
  );
}
