"use client";

import type { KanbanBoard, ProjectTask } from "@/types/projects";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatDate } from "@/lib/format";

const columns: { key: keyof KanbanBoard; label: string }[] = [
  { key: "pending", label: "To do" },
  { key: "in_progress", label: "In progress" },
  { key: "on_hold", label: "On hold" },
  { key: "done", label: "Done" },
  { key: "blocked", label: "Blocked" },
];

function TaskCard({ task }: { task: ProjectTask }) {
  return (
    <div className="rounded-md border bg-card p-3 shadow-sm">
      <p className="text-sm font-medium">{task.title}</p>
      {task.assignee && (
        <p className="mt-1 text-xs text-muted-foreground">{task.assignee.name}</p>
      )}
      <div className="mt-2 flex flex-wrap gap-1">
        <Badge variant="outline" className="text-[10px] capitalize">
          {task.priority}
        </Badge>
        {task.due_date && (
          <Badge variant="secondary" className="text-[10px]">
            {formatDate(task.due_date)}
          </Badge>
        )}
      </div>
      <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
        <div
          className="h-full bg-emerald-600"
          style={{ width: `${task.progress_percent ?? 0}%` }}
        />
      </div>
    </div>
  );
}

export function ProjectKanbanBoard({ board }: { board: KanbanBoard }) {
  return (
    <div className="grid gap-4 lg:grid-cols-5">
      {columns.map((col) => (
        <Card key={col.key} className="bg-muted/20">
          <CardHeader className="pb-2">
            <CardTitle className="text-sm">{col.label}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-2">
            {(board[col.key] ?? []).map((task) => (
              <TaskCard key={task.id} task={task} />
            ))}
            {(board[col.key] ?? []).length === 0 && (
              <p className="text-xs text-muted-foreground">No tasks</p>
            )}
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
