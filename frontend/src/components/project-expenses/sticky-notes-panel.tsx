"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Textarea } from "@/components/ui/textarea";
import { formatDate } from "@/lib/format";
import type { ProjectExpenseNote } from "@/types/project-expenses";

export function StickyNotesPanel({
  notes,
  canAdd,
  onSave,
  onDelete,
}: {
  notes: ProjectExpenseNote[];
  canAdd: boolean;
  onSave: (note: string, noteId?: number) => Promise<void>;
  onDelete?: (noteId: number) => Promise<void>;
}) {
  const [draft, setDraft] = useState("");
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editText, setEditText] = useState("");
  const [saving, setSaving] = useState(false);

  const handleAdd = async () => {
    if (!draft.trim()) return;
    setSaving(true);
    try {
      await onSave(draft.trim());
      setDraft("");
    } finally {
      setSaving(false);
    }
  };

  const handleUpdate = async (noteId: number) => {
    if (!editText.trim()) return;
    setSaving(true);
    try {
      await onSave(editText.trim(), noteId);
      setEditingId(null);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card>
      <CardHeader className="pb-3">
        <CardTitle className="text-base">Sticky Notes</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {canAdd && (
          <div className="space-y-2">
            <Textarea
              value={draft}
              onChange={(e) => setDraft(e.target.value)}
              placeholder="Add a note…"
              rows={2}
            />
            <Button size="sm" onClick={handleAdd} disabled={saving || !draft.trim()}>
              Add Note
            </Button>
          </div>
        )}
        {!notes.length && <p className="text-sm text-muted-foreground">No notes yet</p>}
        {notes.map((note) => (
          <div
            key={note.id}
            className="rounded-lg border border-amber-200/80 bg-amber-50/80 p-3 dark:border-amber-900 dark:bg-amber-950/30"
          >
            {editingId === note.id ? (
              <div className="space-y-2">
                <Textarea value={editText} onChange={(e) => setEditText(e.target.value)} rows={2} />
                <div className="flex gap-2">
                  <Button size="sm" onClick={() => handleUpdate(note.id)} disabled={saving}>
                    Save
                  </Button>
                  <Button size="sm" variant="outline" onClick={() => setEditingId(null)}>
                    Cancel
                  </Button>
                </div>
              </div>
            ) : (
              <>
                <p className="text-sm whitespace-pre-wrap">{note.note}</p>
                <p className="mt-2 text-xs text-muted-foreground">
                  {note.creator?.name ?? "—"}
                  {note.created_at && ` · ${formatDate(note.created_at)}`}
                  {note.updated_at && note.updated_at !== note.created_at && " (edited)"}
                </p>
                {canAdd && (
                  <div className="mt-2 flex gap-2">
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => {
                        setEditingId(note.id);
                        setEditText(note.note);
                      }}
                    >
                      Edit
                    </Button>
                    {onDelete && (
                      <Button size="sm" variant="ghost" className="text-destructive" onClick={() => onDelete(note.id)}>
                        Delete
                      </Button>
                    )}
                  </div>
                )}
              </>
            )}
          </div>
        ))}
      </CardContent>
    </Card>
  );
}
