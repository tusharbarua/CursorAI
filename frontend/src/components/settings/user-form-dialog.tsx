"use client";

import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { DEPARTMENT_OPTIONS, TEAM_ROLE_OPTIONS } from "@/types/users";
import type { User } from "@/types/api";

export interface UserFormValues {
  name: string;
  email: string;
  phone: string;
  designation: string;
  department: string;
  role: string;
  password: string;
  is_active: boolean;
}

interface UserFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  mode: "create" | "edit";
  user?: User | null;
  onSubmit: (values: UserFormValues) => void;
  isSubmitting?: boolean;
}

const emptyValues: UserFormValues = {
  name: "",
  email: "",
  phone: "",
  designation: "",
  department: "",
  role: "sales",
  password: "",
  is_active: true,
};

export function UserFormDialog({
  open,
  onOpenChange,
  mode,
  user,
  onSubmit,
  isSubmitting,
}: UserFormDialogProps) {
  const [values, setValues] = useState<UserFormValues>(emptyValues);
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (!open) return;
    if (mode === "edit" && user) {
      setValues({
        name: user.name ?? "",
        email: user.email ?? "",
        phone: user.phone ?? "",
        designation: user.designation ?? "",
        department: user.department ?? "",
        role: user.roles?.[0] ?? "sales",
        password: "",
        is_active: user.is_active ?? true,
      });
    } else {
      setValues(emptyValues);
    }
    setErrors({});
  }, [open, mode, user]);

  const validate = () => {
    const next: Record<string, string> = {};
    if (!values.name.trim()) next.name = "Full name is required.";
    if (mode === "create") {
      if (!values.email.trim()) next.email = "Email is required.";
      if (!values.password || values.password.length < 8) {
        next.password = "Password must be at least 8 characters.";
      }
    }
    if (!values.role) next.role = "Role is required.";
    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const handleSubmit = () => {
    if (!validate()) return;
    onSubmit(values);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-xl">
        <DialogHeader>
          <DialogTitle>{mode === "create" ? "Create team member" : "Edit team member"}</DialogTitle>
        </DialogHeader>

        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-2 sm:col-span-2">
            <Label htmlFor="user-name">Full name</Label>
            <Input
              id="user-name"
              value={values.name}
              onChange={(e) => setValues((v) => ({ ...v, name: e.target.value }))}
            />
            {errors.name && <p className="text-xs text-red-600">{errors.name}</p>}
          </div>

          <div className="space-y-2">
            <Label htmlFor="user-email">Email</Label>
            <Input
              id="user-email"
              type="email"
              value={values.email}
              disabled={mode === "edit"}
              onChange={(e) => setValues((v) => ({ ...v, email: e.target.value }))}
            />
            {errors.email && <p className="text-xs text-red-600">{errors.email}</p>}
          </div>

          <div className="space-y-2">
            <Label htmlFor="user-phone">Phone</Label>
            <Input
              id="user-phone"
              value={values.phone}
              onChange={(e) => setValues((v) => ({ ...v, phone: e.target.value }))}
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor="user-designation">Designation</Label>
            <Input
              id="user-designation"
              value={values.designation}
              onChange={(e) => setValues((v) => ({ ...v, designation: e.target.value }))}
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor="user-department">Department</Label>
            <Select
              value={values.department || "none"}
              onValueChange={(value) =>
                setValues((v) => ({ ...v, department: value === "none" ? "" : value }))
              }
            >
              <SelectTrigger id="user-department">
                <SelectValue placeholder="Select department" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="none">Not specified</SelectItem>
                {DEPARTMENT_OPTIONS.map((dept) => (
                  <SelectItem key={dept} value={dept}>
                    {dept}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className="space-y-2">
            <Label htmlFor="user-role">Role</Label>
            <Select value={values.role} onValueChange={(role) => setValues((v) => ({ ...v, role }))}>
              <SelectTrigger id="user-role">
                <SelectValue placeholder="Select role" />
              </SelectTrigger>
              <SelectContent>
                {TEAM_ROLE_OPTIONS.map((role) => (
                  <SelectItem key={role.value} value={role.value}>
                    {role.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.role && <p className="text-xs text-red-600">{errors.role}</p>}
          </div>

          {mode === "create" && (
            <div className="space-y-2 sm:col-span-2">
              <Label htmlFor="user-password">Password</Label>
              <Input
                id="user-password"
                type="password"
                value={values.password}
                onChange={(e) => setValues((v) => ({ ...v, password: e.target.value }))}
              />
              {errors.password && <p className="text-xs text-red-600">{errors.password}</p>}
            </div>
          )}

          <div className="flex items-center gap-2 sm:col-span-2">
            <Checkbox
              id="user-active"
              checked={values.is_active}
              onCheckedChange={(checked) =>
                setValues((v) => ({ ...v, is_active: checked === true }))
              }
            />
            <Label htmlFor="user-active">Active user</Label>
          </div>
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button type="button" onClick={handleSubmit} disabled={isSubmitting}>
            {isSubmitting ? "Saving…" : mode === "create" ? "Create user" : "Save changes"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
