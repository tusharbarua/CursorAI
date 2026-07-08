"use client";

import { useState } from "react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ReceiptViewerModal } from "@/components/project-expenses/receipt-viewer-modal";
import { formatBdt, formatDate } from "@/lib/format";
import { expenseTypeLabel } from "@/types/project-expenses";
import type { ExpenseAttachmentInfo, ExpenseDetailLine, ReceivedDetailLine } from "@/types/project-expenses";

function ReceiptCell({
  projectId,
  attachment,
}: {
  projectId: number;
  attachment?: ExpenseAttachmentInfo | null;
}) {
  const [viewerOpen, setViewerOpen] = useState(false);

  if (!attachment?.has_receipt) {
    return <span className="text-xs text-muted-foreground">No receipt</span>;
  }

  return (
    <>
      <Button
        type="button"
        variant="outline"
        size="sm"
        className="h-8 text-xs"
        onClick={() => setViewerOpen(true)}
      >
        View Receipt
      </Button>
      <ReceiptViewerModal
        open={viewerOpen}
        onOpenChange={setViewerOpen}
        projectId={projectId}
        attachment={attachment}
      />
    </>
  );
}

export function ExpenseDetailModal({
  open,
  onOpenChange,
  title,
  lines,
  loading,
  projectId,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  lines: ExpenseDetailLine[];
  loading?: boolean;
  projectId: number;
}) {
  const total = lines.reduce((sum, l) => sum + l.amount, 0);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto backdrop-blur-sm sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
        </DialogHeader>
        {loading ? (
          <p className="text-sm text-muted-foreground">Loading…</p>
        ) : (
          <>
            <div className="overflow-x-auto rounded-lg border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>SN</TableHead>
                    <TableHead>Type</TableHead>
                    <TableHead>Description</TableHead>
                    <TableHead className="text-right">Amount</TableHead>
                    <TableHead>Receipt</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {lines.map((line) => (
                    <TableRow key={`${line.sn}-${line.description}`}>
                      <TableCell>{line.sn}</TableCell>
                      <TableCell className="capitalize">{expenseTypeLabel(line.expense_type)}</TableCell>
                      <TableCell className="max-w-[140px] text-sm">{line.description}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatBdt(line.amount)}</TableCell>
                      <TableCell>
                        <ReceiptCell projectId={projectId} attachment={line.attachment} />
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            <div className="space-y-1 text-sm">
              <p className="font-semibold">Total: {formatBdt(total)}</p>
              {lines[0]?.remarks && <p className="text-muted-foreground">Remarks: {lines[0].remarks}</p>}
              {lines[0]?.added_by && (
                <p className="text-xs text-muted-foreground">
                  Added by {lines[0].added_by}
                  {lines[0].added_at && ` · ${formatDate(lines[0].added_at)}`}
                </p>
              )}
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}

export function ReceivedDetailModal({
  open,
  onOpenChange,
  title,
  lines,
  loading,
  projectId,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  lines: ReceivedDetailLine[];
  loading?: boolean;
  projectId: number;
}) {
  const total = lines.reduce((sum, l) => sum + l.amount, 0);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto backdrop-blur-sm sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
        </DialogHeader>
        {loading ? (
          <p className="text-sm text-muted-foreground">Loading…</p>
        ) : (
          <>
            <div className="overflow-x-auto rounded-lg border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>SN</TableHead>
                    <TableHead>Amount</TableHead>
                    <TableHead>Medium</TableHead>
                    <TableHead>Reference</TableHead>
                    <TableHead>Receipt</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {lines.map((line) => (
                    <TableRow key={line.sn}>
                      <TableCell>{line.sn}</TableCell>
                      <TableCell className="tabular-nums">{formatBdt(line.amount)}</TableCell>
                      <TableCell className="capitalize">{line.medium.replace("_", " ")}</TableCell>
                      <TableCell>{line.reference_no ?? "—"}</TableCell>
                      <TableCell>
                        <ReceiptCell projectId={projectId} attachment={line.attachment} />
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
            <div className="space-y-1 text-sm">
              <p className="font-semibold">Total: {formatBdt(total)}</p>
              {lines[0]?.remarks && <p className="text-muted-foreground">Remarks: {lines[0].remarks}</p>}
              {lines[0]?.received_by && (
                <p className="text-xs text-muted-foreground">
                  Received by {lines[0].received_by}
                  {lines[0].received_at && ` · ${formatDate(lines[0].received_at)}`}
                </p>
              )}
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
