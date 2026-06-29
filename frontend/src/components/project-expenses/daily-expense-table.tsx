"use client";

import { formatBdt, formatDate } from "@/lib/format";
import type { DailyExpenseRow } from "@/types/project-expenses";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ProgressBattery } from "@/components/project-expenses/progress-battery";

export function DailyExpenseTable({
  rows,
  search,
  onExpenseClick,
  onReceivedClick,
  onProgressSave,
  canEditProgress,
}: {
  rows: DailyExpenseRow[];
  search?: string;
  onExpenseClick: (date: string) => void;
  onReceivedClick: (date: string) => void;
  onProgressSave: (date: string, percent: number, remarks?: string) => void;
  canEditProgress: boolean;
}) {
  const filtered = rows.filter((row) => {
    if (!search?.trim()) return true;
    const q = search.toLowerCase();
    return (
      row.date.includes(q) ||
      row.day_counter.toLowerCase().includes(q) ||
      String(row.progress_percent).includes(q) ||
      (row.notes ?? "").toLowerCase().includes(q)
    );
  });

  return (
    <>
      <div className="hidden rounded-lg border md:block">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Day</TableHead>
              <TableHead>Date</TableHead>
              <TableHead className="text-right">Total Expense</TableHead>
              <TableHead className="text-right">Received</TableHead>
              <TableHead>Progress</TableHead>
              <TableHead>Notes</TableHead>
              <TableHead>Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!filtered.length && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  No entries yet
                </TableCell>
              </TableRow>
            )}
            {filtered.map((row) => (
              <DailyRowDesktop
                key={row.date}
                row={row}
                onExpenseClick={onExpenseClick}
                onReceivedClick={onReceivedClick}
                onProgressSave={onProgressSave}
                canEditProgress={canEditProgress}
              />
            ))}
          </TableBody>
        </Table>
      </div>

      <div className="space-y-3 md:hidden">
        {!filtered.length && (
          <p className="rounded-lg border p-4 text-center text-sm text-muted-foreground">No entries yet</p>
        )}
        {filtered.map((row) => (
          <DailyRowMobile
            key={row.date}
            row={row}
            onExpenseClick={onExpenseClick}
            onReceivedClick={onReceivedClick}
            onProgressSave={onProgressSave}
            canEditProgress={canEditProgress}
          />
        ))}
      </div>
    </>
  );
}

function DailyRowDesktop({
  row,
  onExpenseClick,
  onReceivedClick,
  onProgressSave,
  canEditProgress,
}: {
  row: DailyExpenseRow;
  onExpenseClick: (date: string) => void;
  onReceivedClick: (date: string) => void;
  onProgressSave: (date: string, percent: number, remarks?: string) => void;
  canEditProgress: boolean;
}) {
  return (
    <TableRow>
      <TableCell className="font-medium">{row.day_counter}</TableCell>
      <TableCell>{formatDate(row.date)}</TableCell>
      <TableCell className="text-right">
        <Button
          variant="link"
          className="h-auto p-0 font-semibold text-red-600"
          onClick={() => onExpenseClick(row.date)}
          disabled={row.total_expense <= 0}
        >
          {formatBdt(row.total_expense)}
        </Button>
      </TableCell>
      <TableCell className="text-right">
        <Button
          variant="link"
          className="h-auto p-0 font-semibold text-emerald-600"
          onClick={() => onReceivedClick(row.date)}
          disabled={row.total_received <= 0}
        >
          {formatBdt(row.total_received)}
        </Button>
      </TableCell>
      <TableCell>
        <ProgressEditor row={row} canEdit={canEditProgress} onSave={onProgressSave} />
      </TableCell>
      <TableCell className="max-w-[140px] truncate text-sm text-muted-foreground">
        {row.notes ?? "—"}
      </TableCell>
      <TableCell />
    </TableRow>
  );
}

function DailyRowMobile({
  row,
  onExpenseClick,
  onReceivedClick,
  onProgressSave,
  canEditProgress,
}: {
  row: DailyExpenseRow;
  onExpenseClick: (date: string) => void;
  onReceivedClick: (date: string) => void;
  onProgressSave: (date: string, percent: number, remarks?: string) => void;
  canEditProgress: boolean;
}) {
  return (
    <div className="rounded-xl border bg-card p-4 shadow-sm">
      <div className="mb-3 flex items-center justify-between">
        <div>
          <p className="font-semibold">{row.day_counter}</p>
          <p className="text-sm text-muted-foreground">{formatDate(row.date)}</p>
        </div>
      </div>
      <div className="mb-3 grid grid-cols-2 gap-2">
        <button
          type="button"
          className="rounded-lg bg-red-50 px-3 py-2 text-left dark:bg-red-950/30"
          onClick={() => onExpenseClick(row.date)}
          disabled={row.total_expense <= 0}
        >
          <p className="text-xs text-muted-foreground">Expense</p>
          <p className="font-semibold text-red-600">{formatBdt(row.total_expense)}</p>
        </button>
        <button
          type="button"
          className="rounded-lg bg-emerald-50 px-3 py-2 text-left dark:bg-emerald-950/30"
          onClick={() => onReceivedClick(row.date)}
          disabled={row.total_received <= 0}
        >
          <p className="text-xs text-muted-foreground">Received</p>
          <p className="font-semibold text-emerald-600">{formatBdt(row.total_received)}</p>
        </button>
      </div>
      <ProgressEditor row={row} canEdit={canEditProgress} onSave={onProgressSave} />
      {row.notes && <p className="mt-2 text-xs text-muted-foreground">{row.notes}</p>}
    </div>
  );
}

function ProgressEditor({
  row,
  canEdit,
  onSave,
}: {
  row: DailyExpenseRow;
  canEdit: boolean;
  onSave: (date: string, percent: number, remarks?: string) => void;
}) {
  return (
    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
      <ProgressBattery percent={row.progress_percent} />
      {canEdit && (
        <div className="flex items-center gap-2">
          <Input
            type="number"
            min={0}
            max={100}
            defaultValue={row.progress_percent}
            className="h-9 w-16 tabular-nums"
            onBlur={(e) => {
              const val = parseInt(e.target.value, 10);
              if (!Number.isNaN(val) && val !== row.progress_percent) {
                onSave(row.date, val, row.notes ?? undefined);
              }
            }}
          />
          <span className="text-xs text-muted-foreground">%</span>
        </div>
      )}
    </div>
  );
}
