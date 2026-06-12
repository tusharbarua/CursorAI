"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bell } from "lucide-react";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import api from "@/lib/api";
import type { ApiSuccessResponse, PaginatedResponse } from "@/types/api";
import type { AppNotification } from "@/types/notifications";

function notificationHref(notification: AppNotification): string {
  if (notification.data.href) return notification.data.href;
  if (notification.type === "quotation_created" && notification.data.quotation_id) {
    return `/sales/quotations/${notification.data.quotation_id}`;
  }
  if (notification.type === "installation_certificate_issued" && notification.data.certificate_id) {
    return `/projects/certificates/${notification.data.certificate_id}`;
  }
  if (notification.data.project_id) {
    return `/projects/${notification.data.project_id}`;
  }
  return "#";
}

function notificationSummary(notification: AppNotification): string {
  const { data } = notification;
  if (notification.type === "quotation_created") {
    return [
      data.reference && `Reference: ${data.reference}`,
      data.created_by && `Created by: ${data.created_by}`,
      data.customer && `Customer: ${data.customer}`,
      data.quotation_value && `Value: ${data.quotation_value}`,
      data.date && `Date: ${data.date}`,
    ]
      .filter(Boolean)
      .join(" · ");
  }
  if (notification.type === "installation_certificate_issued") {
    return [
      data.reference && `Reference: ${data.reference}`,
      data.customer_name && `Customer: ${data.customer_name}`,
      data.installed_dc_capacity && `DC: ${data.installed_dc_capacity}`,
      data.total_ac_capacity && `AC: ${data.total_ac_capacity}`,
      data.installation_date && `Date: ${data.installation_date}`,
    ]
      .filter(Boolean)
      .join(" · ");
  }
  if (notification.type === "project_task_assigned") {
    return [
      data.project_code && `Project: ${data.project_code}`,
      data.stage_name && `Stage: ${data.stage_name}`,
      data.task_name && `Task: ${data.task_name}`,
      data.due_date && `Due: ${data.due_date}`,
    ]
      .filter(Boolean)
      .join(" · ");
  }
  return Object.values(data).filter(Boolean).slice(0, 2).join(" · ");
}

export function NotificationBell() {
  const queryClient = useQueryClient();

  const { data: unreadCount = 0 } = useQuery({
    queryKey: ["notifications-unread-count"],
    queryFn: async () => {
      const { data: res } = await api.get<ApiSuccessResponse<{ unread_count: number }>>(
        "/core/notifications/unread-count"
      );
      return res.data.unread_count;
    },
    refetchInterval: 60_000,
  });

  const { data: notifications = [] } = useQuery({
    queryKey: ["notifications"],
    queryFn: async () => {
      const { data: res } = await api.get<PaginatedResponse<AppNotification>>(
        "/core/notifications",
        { params: { per_page: 10 } }
      );
      return res.data;
    },
  });

  const markReadMutation = useMutation({
    mutationFn: async (notificationId: string) => {
      await api.post(`/core/notifications/${notificationId}/read`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["notifications"] });
      queryClient.invalidateQueries({ queryKey: ["notifications-unread-count"] });
    },
  });

  const markAllReadMutation = useMutation({
    mutationFn: async () => {
      await api.post("/core/notifications/read-all");
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["notifications"] });
      queryClient.invalidateQueries({ queryKey: ["notifications-unread-count"] });
    },
  });

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" className="relative">
          <Bell className="h-4 w-4" />
          {unreadCount > 0 && (
            <span className="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-primary" />
          )}
          <span className="sr-only">Notifications</span>
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-96">
        <DropdownMenuLabel className="flex items-center justify-between">
          <span>Notifications</span>
          {unreadCount > 0 && (
            <Button
              variant="ghost"
              size="sm"
              className="h-auto px-2 py-1 text-xs"
              disabled={markAllReadMutation.isPending}
              onClick={() => markAllReadMutation.mutate()}
            >
              Mark all read
            </Button>
          )}
        </DropdownMenuLabel>
        <DropdownMenuSeparator />
        {notifications.length === 0 && (
          <div className="px-2 py-6 text-center text-sm text-muted-foreground">
            No notifications yet
          </div>
        )}
        {notifications.map((notification) => (
          <DropdownMenuItem key={notification.id} asChild className="cursor-pointer p-0">
            <Link
              href={notificationHref(notification)}
              className={`block px-2 py-3 ${notification.read_at ? "" : "bg-muted/40"}`}
              onClick={() => {
                if (!notification.read_at) {
                  markReadMutation.mutate(notification.id);
                }
              }}
            >
              <div className="font-medium">{notification.title ?? "Notification"}</div>
              <div className="mt-1 text-xs text-muted-foreground">
                {notificationSummary(notification)}
              </div>
            </Link>
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
