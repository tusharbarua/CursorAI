"use client";

import { useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { KeyRound, Pencil, Plus, UserCheck, UserX } from "lucide-react";
import Link from "next/link";
import { toast } from "sonner";
import { ResetPasswordDialog } from "@/components/settings/reset-password-dialog";
import { UserFormDialog, type UserFormValues } from "@/components/settings/user-form-dialog";
import { PageHeader } from "@/components/shared/page-header";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { useAuthBootstrap } from "@/hooks/use-auth-bootstrap";
import { useIsSuperAdmin } from "@/hooks/use-can-action";
import api from "@/lib/api";
import { getApiErrorMessage } from "@/lib/api-error";
import { useAuthStore } from "@/stores/auth-store";
import type { PaginatedResponse, User } from "@/types/api";
import { TEAM_ROLE_OPTIONS } from "@/types/users";

export default function UsersSettingsPage() {
  const queryClient = useQueryClient();
  const { isLoading: authLoading } = useAuthBootstrap();
  const storeUser = useAuthStore((s) => s.user);
  const canManageUsers = useIsSuperAdmin();

  const [search, setSearch] = useState("");
  const [roleFilter, setRoleFilter] = useState("all");
  const [statusFilter, setStatusFilter] = useState("all");
  const [page, setPage] = useState(1);
  const [formOpen, setFormOpen] = useState(false);
  const [formMode, setFormMode] = useState<"create" | "edit">("create");
  const [editingUser, setEditingUser] = useState<User | null>(null);
  const [resetOpen, setResetOpen] = useState(false);
  const [resetUser, setResetUser] = useState<User | null>(null);
  const [confirmDeactivate, setConfirmDeactivate] = useState<User | null>(null);

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ["users", search, roleFilter, statusFilter, page],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<User>>("/core/users", {
        params: {
          search: search || undefined,
          role: roleFilter !== "all" ? roleFilter : undefined,
          is_active: statusFilter === "all" ? undefined : statusFilter === "active",
          page,
          per_page: 25,
        },
      });
      return res;
    },
  });

  const saveMutation = useMutation({
    mutationFn: async (values: UserFormValues) => {
      const payload = {
        name: values.name.trim(),
        phone: values.phone.trim() || undefined,
        designation: values.designation.trim() || undefined,
        department: values.department.trim() || undefined,
        roles: [values.role],
        is_active: values.is_active,
      };

      if (formMode === "create") {
        await api.post("/core/users", {
          ...payload,
          email: values.email.trim(),
          password: values.password || undefined,
          is_system_account: true,
          system_account_reason: values.system_account_reason?.trim(),
        });
      } else if (editingUser) {
        await api.put(`/core/users/${editingUser.id}`, payload);
      }
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["users"] });
      toast.success(formMode === "create" ? "System account created" : "Login updated");
      setFormOpen(false);
      setEditingUser(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to save user")),
  });

  const deactivateMutation = useMutation({
    mutationFn: async (userId: number) => {
      await api.delete(`/core/users/${userId}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["users"] });
      toast.success("User deactivated");
      setConfirmDeactivate(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to deactivate user")),
  });

  const reactivateMutation = useMutation({
    mutationFn: async (userId: number) => {
      await api.post(`/core/users/${userId}/reactivate`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["users"] });
      toast.success("User reactivated");
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to reactivate user")),
  });

  const resetPasswordMutation = useMutation({
    mutationFn: async ({
      userId,
      password,
      passwordConfirmation,
    }: {
      userId: number;
      password: string;
      passwordConfirmation: string;
    }) => {
      await api.post(`/core/users/${userId}/reset-password`, {
        password,
        password_confirmation: passwordConfirmation,
      });
    },
    onSuccess: () => {
      toast.success("Password reset successfully");
      setResetOpen(false);
      setResetUser(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err, "Failed to reset password")),
  });

  const users = data?.data ?? [];
  const meta = data?.meta;

  const openCreate = () => {
    setFormMode("create");
    setEditingUser(null);
    setFormOpen(true);
  };

  const openEdit = (user: User) => {
    setFormMode("edit");
    setEditingUser(user);
    setFormOpen(true);
  };

  const openResetPassword = (user: User) => {
    setResetUser(user);
    setResetOpen(true);
  };

  const isSelf = (user: User) => user.id === storeUser?.id;

  const readOnlyBanner = useMemo(() => {
    if (authLoading) return null;
    if (canManageUsers) return null;
    return (
      <div className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Read-only view. Only super administrators can create, edit, or deactivate team members.
      </div>
    );
  }, [authLoading, canManageUsers]);

  if (authLoading) {
    return <div className="p-6">Loading user management…</div>;
  }

  return (
    <div className="flex flex-1 flex-col gap-6 p-6">
      <PageHeader
        title="User Management"
        description="Manage logins for employee-linked users: roles, activate/deactivate, and password reset. Employee identity is created in HR."
      >
        {canManageUsers && (
          <Button onClick={openCreate} variant="outline">
            <Plus className="mr-2 h-4 w-4" />
            Create system / non-employee account
          </Button>
        )}
      </PageHeader>

      <div className="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-950">
        Employee logins are created from{" "}
        <Link href="/hr/employees/new" className="font-medium underline">
          HR → New employee
        </Link>{" "}
        (Create New Login or Link Existing User). Normal “Create user” is disabled here.
      </div>

      {readOnlyBanner}

      <div className="flex flex-wrap items-center gap-3">
        <SearchInput
          value={search}
          onChange={(value) => {
            setSearch(value);
            setPage(1);
          }}
          placeholder="Search name, email, phone, designation…"
          className="max-w-sm"
        />
        <Select
          value={roleFilter}
          onValueChange={(value) => {
            setRoleFilter(value);
            setPage(1);
          }}
        >
          <SelectTrigger className="w-44">
            <SelectValue placeholder="All roles" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All roles</SelectItem>
            {TEAM_ROLE_OPTIONS.map((role) => (
              <SelectItem key={role.value} value={role.value}>
                {role.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select
          value={statusFilter}
          onValueChange={(value) => {
            setStatusFilter(value);
            setPage(1);
          }}
        >
          <SelectTrigger className="w-40">
            <SelectValue placeholder="All statuses" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            <SelectItem value="active">Active</SelectItem>
            <SelectItem value="inactive">Inactive</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Name</TableHead>
              <TableHead>Email</TableHead>
              <TableHead>Linked employee</TableHead>
              <TableHead>Roles</TableHead>
              <TableHead>Type</TableHead>
              <TableHead>Status</TableHead>
              {canManageUsers && <TableHead className="text-right">Actions</TableHead>}
            </TableRow>
          </TableHeader>
          <TableBody>
            {isLoading && (
              <TableRow>
                <TableCell colSpan={canManageUsers ? 7 : 6} className="text-center text-muted-foreground">
                  Loading users…
                </TableCell>
              </TableRow>
            )}
            {isError && (
              <TableRow>
                <TableCell colSpan={canManageUsers ? 7 : 6} className="text-center text-red-600">
                  {getApiErrorMessage(error, "Failed to load users")}
                </TableCell>
              </TableRow>
            )}
            {!isLoading && !isError && users.length === 0 && (
              <TableRow>
                <TableCell colSpan={canManageUsers ? 7 : 6} className="text-center text-muted-foreground">
                  No users found.
                </TableCell>
              </TableRow>
            )}
            {users.map((user) => (
              <TableRow key={user.id}>
                <TableCell className="font-medium">{user.name}</TableCell>
                <TableCell>{user.email}</TableCell>
                <TableCell>
                  {user.linked_employee ? (
                    <Link
                      href={`/hr/employees/${user.linked_employee.id}`}
                      className="text-emerald-700 underline"
                    >
                      {user.linked_employee.employee_code}
                      {user.linked_employee.full_name
                        ? ` · ${user.linked_employee.full_name}`
                        : ""}
                    </Link>
                  ) : (
                    <span className="text-muted-foreground">—</span>
                  )}
                </TableCell>
                <TableCell>
                  <div className="flex flex-wrap gap-1">
                    {user.roles?.map((role) => (
                      <Badge key={role} variant="outline">
                        {role}
                      </Badge>
                    ))}
                  </div>
                </TableCell>
                <TableCell>
                  <Badge variant={user.is_system_account ? "secondary" : "outline"}>
                    {user.is_system_account ? "System" : "Employee login"}
                  </Badge>
                </TableCell>
                <TableCell>
                  <Badge variant={user.is_active ? "default" : "secondary"}>
                    {user.is_active ? "Active" : "Inactive"}
                  </Badge>
                </TableCell>
                {canManageUsers && (
                  <TableCell>
                    <div className="flex justify-end gap-1">
                      <Button size="icon" variant="ghost" onClick={() => openEdit(user)} title="Edit user">
                        <Pencil className="h-4 w-4" />
                      </Button>
                      <Button
                        size="icon"
                        variant="ghost"
                        onClick={() => openResetPassword(user)}
                        title="Reset password"
                      >
                        <KeyRound className="h-4 w-4" />
                      </Button>
                      {user.is_active ? (
                        <Button
                          size="icon"
                          variant="ghost"
                          disabled={isSelf(user)}
                          onClick={() => setConfirmDeactivate(user)}
                          title="Deactivate user"
                        >
                          <UserX className="h-4 w-4 text-red-500" />
                        </Button>
                      ) : (
                        <Button
                          size="icon"
                          variant="ghost"
                          onClick={() => reactivateMutation.mutate(user.id)}
                          title="Reactivate user"
                        >
                          <UserCheck className="h-4 w-4 text-emerald-600" />
                        </Button>
                      )}
                    </div>
                  </TableCell>
                )}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {meta && <PaginationBar meta={meta} page={page} onPageChange={setPage} />}

      <UserFormDialog
        open={formOpen}
        onOpenChange={setFormOpen}
        mode={formMode}
        user={editingUser}
        systemAccountOnly={formMode === "create"}
        onSubmit={(values) => saveMutation.mutate(values)}
        isSubmitting={saveMutation.isPending}
      />

      <ResetPasswordDialog
        open={resetOpen}
        onOpenChange={setResetOpen}
        user={resetUser}
        onSubmit={(password, passwordConfirmation) => {
          if (!resetUser) return;
          resetPasswordMutation.mutate({
            userId: resetUser.id,
            password,
            passwordConfirmation,
          });
        }}
        isSubmitting={resetPasswordMutation.isPending}
      />

      <Dialog open={!!confirmDeactivate} onOpenChange={(open) => !open && setConfirmDeactivate(null)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>Deactivate user</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-muted-foreground">
            Deactivate <strong>{confirmDeactivate?.name}</strong>? They will no longer be able to sign in.
          </p>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setConfirmDeactivate(null)}>
              Cancel
            </Button>
            <Button
              type="button"
              variant="destructive"
              disabled={deactivateMutation.isPending}
              onClick={() => confirmDeactivate && deactivateMutation.mutate(confirmDeactivate.id)}
            >
              {deactivateMutation.isPending ? "Deactivating…" : "Deactivate"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
