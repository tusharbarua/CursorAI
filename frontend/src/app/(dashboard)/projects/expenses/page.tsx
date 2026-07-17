"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft, Plus, Receipt } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { PaginationBar } from "@/components/shared/pagination-bar";
import { SearchInput } from "@/components/shared/search-input";
import { Button } from "@/components/ui/button";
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Textarea } from "@/components/ui/textarea";
import { useCanPerformAction } from "@/hooks/use-can-action";
import api from "@/lib/api";
import { ACTION_PERMISSIONS } from "@/lib/action-permissions";
import { normalizeRoles } from "@/lib/default-home-route";
import { useAuthStore } from "@/stores/auth-store";
import { toast } from "sonner";
import type { ApiSuccessResponse, PaginatedResponse, User } from "@/types/api";
import type { Customer } from "@/types/crm";
import type { Project, ProjectStatus } from "@/types/projects";

type CreateMode = "existing_customer" | "new_customer";

const VIEW_ALL_ROLES = ["super-admin", "director", "accounts", "hr"] as const;

export default function ProjectExpensesHubPage() {
  const router = useRouter();
  const authUser = useAuthStore((s) => s.user);
  const roles = normalizeRoles(authUser?.roles);
  const canViewAll = roles.some((role) =>
    VIEW_ALL_ROLES.includes(role as (typeof VIEW_ALL_ROLES)[number])
  );
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);
  const [scope, setScope] = useState<"own" | "all">(canViewAll ? "all" : "own");
  const [createOpen, setCreateOpen] = useState(false);
  const [creating, setCreating] = useState(false);
  const [existingProjectId, setExistingProjectId] = useState("");
  const [customerMode, setCustomerMode] = useState<CreateMode>("existing_customer");
  const [form, setForm] = useState({
    name: "",
    customer_id: "",
    customer_name: "",
    customer_phone: "",
    customer_email: "",
    site_address: "",
    start_date: "",
    project_manager_id: "",
    notes: "",
  });
  const canCreate = useCanPerformAction(ACTION_PERMISSIONS.projectExpense.create);

  const expenseAccess = useMemo(() => {
    if (canViewAll && scope === "all") return "all";
    return "own";
  }, [canViewAll, scope]);

  const { data: customers } = useQuery({
    queryKey: ["customers-lookup-expense"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Customer>>("/sales/customers", {
        params: { per_page: 200 },
      });
      return res.data;
    },
    enabled: createOpen,
  });

  const { data: users } = useQuery({
    queryKey: ["users-lookup-expense"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<User>>("/core/users", {
        params: { per_page: 100 },
      });
      return res.data;
    },
    enabled: createOpen,
  });

  const { data: allProjects } = useQuery({
    queryKey: ["projects-expense-picker", expenseAccess],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: { per_page: 200, expense_access: expenseAccess },
      });
      return res.data;
    },
    enabled: createOpen,
  });

  const { data, isLoading } = useQuery({
    queryKey: ["projects-expense-hub", search, status, page, expenseAccess, authUser?.id],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<Project>>("/projects", {
        params: {
          search: search || undefined,
          status: status === "all" ? undefined : status,
          page,
          per_page: 30,
          expense_access: expenseAccess,
        },
      });
      return res;
    },
  });

  const resetForm = () => {
    setForm({
      name: "",
      customer_id: "",
      customer_name: "",
      customer_phone: "",
      customer_email: "",
      site_address: "",
      start_date: "",
      project_manager_id: "",
      notes: "",
    });
    setCustomerMode("existing_customer");
    setExistingProjectId("");
  };

  const handleCreate = async () => {
    if (!form.name.trim()) {
      toast.error("Project name is required");
      return;
    }

    setCreating(true);
    try {
      let customerId = form.customer_id ? Number(form.customer_id) : null;

      if (customerMode === "new_customer") {
        if (!form.customer_name.trim()) {
          toast.error("Customer name is required");
          return;
        }
        const { data: customerRes } = await api.post<ApiSuccessResponse<Customer>>("/sales/customers", {
          name: form.customer_name.trim(),
          phone: form.customer_phone || undefined,
          email: form.customer_email || undefined,
          customer_type: "commercial",
        });
        customerId = customerRes.data.id;
      } else if (!customerId) {
        toast.error("Select a customer or create a new one");
        return;
      }

      const code = `EXP-${Date.now().toString().slice(-8)}`;
      const { data: res } = await api.post<ApiSuccessResponse<Project>>("/projects", {
        project_code: code,
        name: form.name.trim(),
        customer_id: customerId,
        project_type: "commercial",
        status: "active",
        site_address: form.site_address || undefined,
        start_date: form.start_date || undefined,
        project_manager_id: form.project_manager_id ? Number(form.project_manager_id) : undefined,
        engineering_notes: form.notes || undefined,
      });

      setCreateOpen(false);
      resetForm();
      toast.success("Project created");
      router.push(`/projects/expenses/${res.data.id}`);
    } catch {
      toast.error("Could not create project");
    } finally {
      setCreating(false);
    }
  };

  const projectCount = data?.meta?.total ?? 0;
  const creatorLabel = (project: Project) => {
    const name = project.creator?.name ?? (project.created_by ? "—" : "Unknown/Legacy");
    const role = project.creator?.roles?.[0];
    return role ? `${name} · ${role}` : name;
  };

  return (
    <div className="flex flex-1 flex-col gap-3 p-3 sm:p-4">
      <div className="flex flex-col gap-2 border-b border-border pb-3 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-2">
          <Receipt className="h-5 w-5 shrink-0 text-red-600" />
          <div>
            <h1 className="text-lg font-semibold leading-tight">Expense Tracking</h1>
            <p className="text-xs text-muted-foreground">
              {projectCount} project{projectCount === 1 ? "" : "s"}
            </p>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <Button variant="outline" size="sm" asChild>
            <Link href="/projects">
              <ArrowLeft className="mr-1.5 h-3.5 w-3.5" />
              Projects
            </Link>
          </Button>
          {canCreate && (
            <Button size="sm" onClick={() => setCreateOpen(true)}>
              <Plus className="mr-1.5 h-3.5 w-3.5" />
              Create Project
            </Button>
          )}
        </div>
      </div>

      <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
        {canViewAll ? (
          <Tabs
            value={scope}
            onValueChange={(v) => {
              setScope(v as "own" | "all");
              setPage(1);
            }}
            className="w-full sm:w-auto"
          >
            <TabsList>
              <TabsTrigger value="all">All Projects</TabsTrigger>
              <TabsTrigger value="own">My Projects</TabsTrigger>
            </TabsList>
          </Tabs>
        ) : (
          <p className="text-xs font-medium text-muted-foreground">My Projects</p>
        )}
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search projects…"
          className="w-full sm:max-w-xs"
        />
        <Select
          value={status}
          onValueChange={(v) => {
            setStatus(v);
            setPage(1);
          }}
        >
          <SelectTrigger className="h-9 w-full sm:w-[140px]">
            <SelectValue placeholder="Status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All statuses</SelectItem>
            {(["planning", "active", "on_hold", "completed", "cancelled"] as ProjectStatus[]).map((s) => (
              <SelectItem key={s} value={s}>
                {s.replace(/_/g, " ")}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="overflow-hidden rounded-lg border">
        <div className="divide-y">
          {isLoading && (
            <p className="px-3 py-6 text-center text-sm text-muted-foreground">Loading…</p>
          )}
          {!isLoading && !data?.data?.length && (
            <p className="px-3 py-6 text-center text-sm text-muted-foreground">No projects found</p>
          )}
          {data?.data?.map((project) => (
            <div
              key={project.id}
              className="flex items-center gap-3 px-3 py-2.5 transition-colors hover:bg-muted/40"
            >
              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                  <span className="font-medium leading-tight">{project.name}</span>
                  <span className="font-mono text-[11px] text-muted-foreground">{project.project_code}</span>
                </div>
                <p className="truncate text-xs text-muted-foreground">
                  {project.customer?.name ?? "—"}
                  {project.site_address ? ` · ${project.site_address}` : ""}
                  {" · Created by "}
                  {creatorLabel(project)}
                </p>
              </div>
              <span className="hidden shrink-0 text-[11px] capitalize text-muted-foreground sm:inline">
                {project.status?.replace(/_/g, " ")}
              </span>
              <Button asChild size="sm" className="h-8 shrink-0 bg-red-600 px-3 hover:bg-red-500">
                <Link href={`/projects/expenses/${project.id}`}>Open</Link>
              </Button>
            </div>
          ))}
        </div>
      </div>

      {data?.meta && (
        <PaginationBar meta={data.meta} page={page} onPageChange={setPage} />
      )}

      <Dialog
        open={createOpen}
        onOpenChange={(open) => {
          setCreateOpen(open);
          if (!open) resetForm();
        }}
      >
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>Expense tracking project</DialogTitle>
          </DialogHeader>

          <Tabs defaultValue="open">
            <TabsList className="grid w-full grid-cols-2">
              <TabsTrigger value="open">Open Existing</TabsTrigger>
              <TabsTrigger value="create">Create New</TabsTrigger>
            </TabsList>

            <TabsContent value="open" className="space-y-3 pt-3">
              <div className="space-y-1">
                <Label>Select project</Label>
                <Select value={existingProjectId} onValueChange={setExistingProjectId}>
                  <SelectTrigger className="h-10">
                    <SelectValue placeholder="Choose a project" />
                  </SelectTrigger>
                  <SelectContent>
                    {allProjects?.map((p) => (
                      <SelectItem key={p.id} value={String(p.id)}>
                        {p.name} ({p.project_code})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <Button
                className="w-full"
                disabled={!existingProjectId}
                onClick={() => router.push(`/projects/expenses/${existingProjectId}`)}
              >
                Open Project Expense
              </Button>
            </TabsContent>

            <TabsContent value="create" className="space-y-3 pt-3">
              <div className="space-y-1">
                <Label>Project Name *</Label>
                <Input
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                  className="h-10"
                />
              </div>

              <div className="space-y-2">
                <Label>Customer</Label>
                <div className="flex gap-2">
                  <Button
                    type="button"
                    size="sm"
                    variant={customerMode === "existing_customer" ? "default" : "outline"}
                    onClick={() => setCustomerMode("existing_customer")}
                  >
                    Existing
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant={customerMode === "new_customer" ? "default" : "outline"}
                    onClick={() => setCustomerMode("new_customer")}
                  >
                    New Customer
                  </Button>
                </div>
              </div>

              {customerMode === "existing_customer" ? (
                <div className="space-y-1">
                  <Label>Select customer</Label>
                  <Select value={form.customer_id} onValueChange={(v) => setForm({ ...form, customer_id: v })}>
                    <SelectTrigger className="h-10">
                      <SelectValue placeholder="Select customer" />
                    </SelectTrigger>
                    <SelectContent>
                      {customers?.map((c) => (
                        <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              ) : (
                <div className="grid gap-2 sm:grid-cols-2">
                  <div className="space-y-1 sm:col-span-2">
                    <Label>Customer Name *</Label>
                    <Input
                      value={form.customer_name}
                      onChange={(e) => setForm({ ...form, customer_name: e.target.value })}
                      className="h-10"
                    />
                  </div>
                  <div className="space-y-1">
                    <Label>Phone</Label>
                    <Input
                      value={form.customer_phone}
                      onChange={(e) => setForm({ ...form, customer_phone: e.target.value })}
                      className="h-10"
                    />
                  </div>
                  <div className="space-y-1">
                    <Label>Email (optional)</Label>
                    <Input
                      type="email"
                      value={form.customer_email}
                      onChange={(e) => setForm({ ...form, customer_email: e.target.value })}
                      className="h-10"
                    />
                  </div>
                </div>
              )}

              <div className="space-y-1">
                <Label>Project Location</Label>
                <Input
                  value={form.site_address}
                  onChange={(e) => setForm({ ...form, site_address: e.target.value })}
                  className="h-10"
                />
              </div>

              <div className="grid gap-2 sm:grid-cols-2">
                <div className="space-y-1">
                  <Label>Start Date</Label>
                  <Input
                    type="date"
                    value={form.start_date}
                    onChange={(e) => setForm({ ...form, start_date: e.target.value })}
                    className="h-10"
                  />
                </div>
                <div className="space-y-1">
                  <Label>Assigned Team</Label>
                  <Select
                    value={form.project_manager_id}
                    onValueChange={(v) => setForm({ ...form, project_manager_id: v })}
                  >
                    <SelectTrigger className="h-10">
                      <SelectValue placeholder="Select team lead" />
                    </SelectTrigger>
                    <SelectContent>
                      {users?.map((u) => (
                        <SelectItem key={u.id} value={String(u.id)}>{u.name}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              </div>

              <div className="space-y-1">
                <Label>Notes</Label>
                <Textarea
                  value={form.notes}
                  onChange={(e) => setForm({ ...form, notes: e.target.value })}
                  rows={2}
                />
              </div>

              <DialogFooter className="gap-2 sm:justify-end">
                <Button variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
                <Button onClick={handleCreate} disabled={creating}>
                  {creating ? "Creating…" : "Create & Open"}
                </Button>
              </DialogFooter>
            </TabsContent>
          </Tabs>
        </DialogContent>
      </Dialog>
    </div>
  );
}
