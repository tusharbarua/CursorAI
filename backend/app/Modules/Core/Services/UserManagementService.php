<?php

namespace App\Modules\Core\Services;

use App\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\UserSession;
use App\Services\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

class UserManagementService
{
    /** @var list<string> */
    public const ASSIGNABLE_ROLES = [
        'super-admin',
        'director',
        'accounts',
        'sales',
        'procurement',
        'engineer',
        'store-manager',
        'hr',
        'viewer',
    ];

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = User::query()
            ->where('organization_id', $organizationId)
            ->with('roles');

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%")
                    ->orWhere('designation', 'ilike', "%{$search}%")
                    ->orWhere('department', 'ilike', "%{$search}%");
            });
        }

        if ($role = $filters['role'] ?? null) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    public function create(int $organizationId, array $data, User $actor): User
    {
        $roles = $this->normalizeRoles($data['roles'] ?? []);
        $this->assertRoleAssignmentAllowed($actor, $roles);

        $user = User::create([
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'phone' => $data['phone'] ?? null,
            'designation' => $data['designation'] ?? null,
            'department' => $data['department'] ?? null,
            'employee_code' => $data['employee_code'] ?? null,
            'has_financial_access' => $data['has_financial_access'] ?? $this->financialAccessForRoles($roles),
            'is_active' => $data['is_active'] ?? true,
        ]);

        $user->syncRoles($roles);

        AuditService::logSensitiveAction(
            event: 'core.user.created',
            module: 'core',
            model: $user,
            newValues: $this->auditSnapshot($user->fresh('roles')),
            description: "User {$user->email} created by {$actor->email}"
        );

        return $user->fresh('roles');
    }

    public function update(User $user, array $data, User $actor): User
    {
        $this->assertCanManageTarget($actor, $user);

        $roles = isset($data['roles']) ? $this->normalizeRoles($data['roles']) : null;
        if ($roles !== null) {
            $this->assertRoleAssignmentAllowed($actor, $roles, $user);
        }

        $payload = [];
        foreach (['name', 'phone', 'designation', 'department', 'employee_code', 'is_active', 'has_financial_access'] as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = $data[$key];
            }
        }

        if ($roles !== null && ! array_key_exists('has_financial_access', $payload)) {
            $payload['has_financial_access'] = $this->financialAccessForRoles($roles);
        }

        $before = $this->auditSnapshot($user->load('roles'));
        $user->update($payload);

        if ($roles !== null) {
            $user->syncRoles($roles);
        }

        $after = $this->auditSnapshot($user->fresh('roles'));

        AuditService::logSensitiveAction(
            event: 'core.user.updated',
            module: 'core',
            model: $user,
            oldValues: $before,
            newValues: $after,
            description: "User {$user->email} updated by {$actor->email}"
        );

        return $user->fresh('roles');
    }

    public function deactivate(User $user, User $actor): User
    {
        if ($user->id === $actor->id) {
            throw new InvalidArgumentException('You cannot deactivate your own account.');
        }

        $this->assertCanManageTarget($actor, $user);

        $before = $this->auditSnapshot($user->load('roles'));
        $user->update(['is_active' => false]);
        $this->revokeSessions($user);

        AuditService::logSensitiveAction(
            event: 'core.user.deactivated',
            module: 'core',
            model: $user,
            oldValues: $before,
            newValues: $this->auditSnapshot($user->fresh('roles')),
            description: "User {$user->email} deactivated by {$actor->email}"
        );

        return $user->fresh('roles');
    }

    public function reactivate(User $user, User $actor): User
    {
        $this->assertCanManageTarget($actor, $user);

        $before = $this->auditSnapshot($user->load('roles'));
        $user->update(['is_active' => true]);

        AuditService::logSensitiveAction(
            event: 'core.user.reactivated',
            module: 'core',
            model: $user,
            oldValues: $before,
            newValues: $this->auditSnapshot($user->fresh('roles')),
            description: "User {$user->email} reactivated by {$actor->email}"
        );

        return $user->fresh('roles');
    }

    public function resetPassword(User $user, string $password, User $actor): void
    {
        $this->assertCanManageTarget($actor, $user);

        $user->password = $password;
        $user->save();
        $this->revokeSessions($user);
        $user->tokens()->delete();

        AuditService::logSensitiveAction(
            event: 'core.user.password_reset',
            module: 'core',
            model: $user,
            description: "Password reset for {$user->email} by {$actor->email}"
        );
    }

    public function ensureSuperAdmin(User $actor): void
    {
        if (! $actor->hasRole('super-admin')) {
            abort(403, 'Only super administrators can manage users.');
        }
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    protected function normalizeRoles(array $roles): array
    {
        $normalized = array_values(array_unique(array_filter(array_map('strval', $roles))));

        foreach ($normalized as $role) {
            if (! in_array($role, self::ASSIGNABLE_ROLES, true)) {
                throw new InvalidArgumentException("Invalid role: {$role}");
            }
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('At least one role is required.');
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function assertRoleAssignmentAllowed(User $actor, array $roles, ?User $target = null): void
    {
        if (in_array('super-admin', $roles, true) && ! $actor->hasRole('super-admin')) {
            throw new InvalidArgumentException('Only super administrators can assign the super-admin role.');
        }

        if ($target && $target->hasRole('super-admin') && ! $actor->hasRole('super-admin')) {
            throw new InvalidArgumentException('Only super administrators can modify super-admin accounts.');
        }
    }

    protected function assertCanManageTarget(User $actor, User $target): void
    {
        if ($target->organization_id !== $actor->organization_id) {
            abort(404);
        }

        if ($target->hasRole('super-admin') && ! $actor->hasRole('super-admin')) {
            throw new InvalidArgumentException('Only super administrators can modify super-admin accounts.');
        }
    }

    /**
     * @param  list<string>  $roles
     */
    protected function financialAccessForRoles(array $roles): bool
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roles)
            ->where('has_financial_access', true)
            ->exists();
    }

    protected function revokeSessions(User $user): void
    {
        UserSession::query()
            ->where('user_id', $user->id)
            ->update(['is_active' => false]);
    }

    protected function auditSnapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'designation' => $user->designation,
            'department' => $user->department,
            'is_active' => $user->is_active,
            'has_financial_access' => $user->has_financial_access,
            'roles' => $user->roles->pluck('name')->values()->all(),
        ];
    }
}
