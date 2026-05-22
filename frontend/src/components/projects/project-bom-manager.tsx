"use client";

import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Badge } from "@/components/ui/badge";
import { formatBdt } from "@/lib/format";
import type { ProjectBom } from "@/types/projects";

export function ProjectBomManager({ boms }: { boms: ProjectBom[] }) {
  const bom = boms[0];
  const items = bom?.line_items ?? [];

  if (!bom) {
    return <p className="text-sm text-muted-foreground">No BOM generated yet.</p>;
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <span className="font-mono">BOM v{bom.version}</span>
        <Badge variant="outline" className="capitalize">{bom.status}</Badge>
        <span>Est. {formatBdt(bom.estimated_cost)}</span>
      </div>
      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Item</TableHead>
              <TableHead className="text-right">Required</TableHead>
              <TableHead className="text-right">Reserved</TableHead>
              <TableHead className="text-right">Delivered</TableHead>
              <TableHead className="text-right">Installed</TableHead>
              <TableHead className="text-right">Remaining</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {items.map((item) => {
              const remaining = item.required_quantity - item.installed_quantity;
              return (
                <TableRow key={item.id}>
                  <TableCell>{item.description}</TableCell>
                  <TableCell className="text-right tabular-nums">{item.required_quantity}</TableCell>
                  <TableCell className="text-right tabular-nums">{item.reserved_quantity}</TableCell>
                  <TableCell className="text-right tabular-nums">{item.delivered_quantity}</TableCell>
                  <TableCell className="text-right tabular-nums">{item.installed_quantity}</TableCell>
                  <TableCell className="text-right tabular-nums font-medium">{remaining}</TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </div>
    </div>
  );
}
