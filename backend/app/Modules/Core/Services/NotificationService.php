<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\User;
use App\Support\FinancialDataPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    /**
     * @param  list<string>  $roleNames
     * @param  array<string, mixed>  $payload
     */
    public function notifyRoles(
        int $organizationId,
        array $roleNames,
        array $payload,
        ?int $excludeUserId = null
    ): void {
        $recipients = $this->usersForRoles($organizationId, $roleNames, $excludeUserId);

        foreach ($recipients as $userId) {
            $this->notifyUser($organizationId, $userId, $payload);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function notifyUser(int $organizationId, int $userId, array $payload): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'type' => (string) ($payload['type'] ?? 'general'),
            'notifiable_type' => User::class,
            'notifiable_id' => $userId,
            'data' => json_encode($payload['data'] ?? []),
            'title' => $payload['title'] ?? null,
            'module' => $payload['module'] ?? null,
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function notifyQuotationCreated(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyDocumentCreated(
            $organizationId,
            'quotation_created',
            'New Quotation Created',
            'sales',
            $context,
            $excludeUserId
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyDocumentCreated(
        int $organizationId,
        string $type,
        string $title,
        string $module,
        array $data,
        ?int $excludeUserId = null
    ): void {
        $this->notifyRoles(
            $organizationId,
            FinancialDataPolicy::FINANCIAL_NOTIFICATION_ROLES,
            [
                'type' => $type,
                'title' => $title,
                'module' => $module,
                'data' => $data,
            ],
            $excludeUserId
        );
    }

    public function notifyInstallationCertificateIssued(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'installation_certificate_issued',
                'title' => 'Solar Installation Certificate Issued',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectCreatedFromQuotation(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director', 'sales'],
            [
                'type' => 'project_created',
                'title' => 'Project Created from Sold Quotation',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectTaskAssigned(int $organizationId, int $userId, array $context): void
    {
        $this->notifyUser($organizationId, $userId, [
            'type' => 'project_task_assigned',
            'title' => 'New Project Task Assigned',
            'module' => 'projects',
            'data' => $context,
        ]);
    }

    public function notifyProjectStageAssigned(int $organizationId, int $userId, array $context): void
    {
        $this->notifyUser($organizationId, $userId, [
            'type' => 'project_stage_assigned',
            'title' => 'Project Stage Assignment',
            'module' => 'projects',
            'data' => $context,
        ]);
    }

    public function notifyProjectTaskDone(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'project_task_done',
                'title' => 'Project Task Completed',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectStageSubmitted(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'project_stage_submitted',
                'title' => 'Stage Submitted for Approval',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectStageApproved(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'project_stage_approved',
                'title' => 'Project Stage Approved',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectStageRejected(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'project_stage_rejected',
                'title' => 'Project Stage Rejected',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectBomApproved(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'project_bom_approved',
                'title' => 'Project BOM Approved',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyProjectBomCostingFinalized(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director'],
            [
                'type' => 'project_bom_costing_finalized',
                'title' => 'BOM Costing Finalized',
                'module' => 'projects',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyLeaveSubmitted(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director', 'hr'],
            [
                'type' => 'leave_request_submitted',
                'title' => 'Leave Request Pending Approval',
                'module' => 'hr',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyLeaveApproved(int $organizationId, array $context): void
    {
        $employeeUserId = $this->employeeUserId($context['employee_id'] ?? null);

        if ($employeeUserId) {
            $this->notifyUser($organizationId, $employeeUserId, [
                'type' => 'leave_request_approved',
                'title' => 'Leave Request Approved',
                'module' => 'hr',
                'data' => $context,
            ]);
        }
    }

    public function notifyLeaveRejected(int $organizationId, array $context): void
    {
        $employeeUserId = $this->employeeUserId($context['employee_id'] ?? null);

        if ($employeeUserId) {
            $this->notifyUser($organizationId, $employeeUserId, [
                'type' => 'leave_request_rejected',
                'title' => 'Leave Request Rejected',
                'module' => 'hr',
                'data' => $context,
            ]);
        }
    }

    public function notifyPayrollGenerated(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director', 'hr', 'accounts'],
            [
                'type' => 'payroll_generated',
                'title' => 'Payroll Generated',
                'module' => 'hr',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function notifyEmployeeOnboarded(int $organizationId, array $context, ?int $excludeUserId = null): void
    {
        $this->notifyRoles(
            $organizationId,
            ['super-admin', 'director', 'hr'],
            [
                'type' => 'employee_onboarded',
                'title' => 'Employee Onboarded',
                'module' => 'hr',
                'data' => $context,
            ],
            $excludeUserId
        );
    }

    public function paginateForUser(int $organizationId, int $userId, int $perPage = 20): LengthAwarePaginator
    {
        return DB::table('notifications')
            ->where('organization_id', $organizationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->through(fn ($row) => $this->transformRow($row));
    }

    public function unreadCount(int $organizationId, int $userId): int
    {
        return (int) DB::table('notifications')
            ->where('organization_id', $organizationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function markRead(int $organizationId, int $userId, string $notificationId): bool
    {
        return DB::table('notifications')
            ->where('organization_id', $organizationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->where('id', $notificationId)
            ->update(['read_at' => now(), 'updated_at' => now()]) > 0;
    }

    public function markAllRead(int $organizationId, int $userId): int
    {
        return DB::table('notifications')
            ->where('organization_id', $organizationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @return Collection<int, int>
     */
    protected function usersForRoles(int $organizationId, array $roleNames, ?int $excludeUserId = null): Collection
    {
        $query = User::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roleNames));

        if ($excludeUserId) {
            $query->where('id', '!=', $excludeUserId);
        }

        return $query->pluck('id');
    }

    protected function employeeUserId(?int $employeeId): ?int
    {
        if (! $employeeId) {
            return null;
        }

        return (int) DB::table('employees')->where('id', $employeeId)->value('user_id') ?: null;
    }

    protected function transformRow(object $row): array
    {
        $data = json_decode((string) $row->data, true);

        return [
            'id' => $row->id,
            'type' => $row->type,
            'title' => $row->title,
            'module' => $row->module,
            'data' => is_array($data) ? $data : [],
            'read_at' => $row->read_at,
            'created_at' => $row->created_at,
        ];
    }
}
