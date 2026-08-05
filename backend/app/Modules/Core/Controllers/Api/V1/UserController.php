<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\UserResource;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

class UserController extends ApiController
{
    public function __construct(
        protected UserManagementService $users
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->users->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'role', 'is_active']),
            $request->integer('per_page', 25)
        );

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => UserResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'links' => (object) [],
        ]);
    }

    /**
     * Super-Admin-only: create a system / non-employee account with audited reason.
     * Employee identity/logins must be created via HR employee onboarding.
     */
    public function store(Request $request): JsonResponse
    {
        $this->users->ensureSuperAdmin($request->user());

        if (! $request->boolean('is_system_account')) {
            return $this->error(
                'Employee logins must be created from HR → Employees. Use “Create System / Non-Employee Account” only for non-employee accounts.',
                422,
                ['is_system_account' => ['Set is_system_account=true and provide system_account_reason for non-employee accounts.']]
            );
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'designation' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'employee_code' => ['nullable', 'string', 'max:30'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'in:'.implode(',', UserManagementService::ASSIGNABLE_ROLES)],
            'has_financial_access' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'is_system_account' => ['required', 'accepted'],
            'system_account_reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        try {
            $user = $this->users->createSystemAccount($request->user()->organization_id, $validated, $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (RoleDoesNotExist) {
            return $this->error('Selected role is not configured for this organization. Run production master-data seeder.', 422);
        }

        return $this->success(new UserResource($user), 'System account created', 201);
    }

    public function show(User $user): JsonResponse
    {
        return $this->success(new UserResource($user->load(['roles', 'permissions', 'employee'])));
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->users->ensureSuperAdmin($request->user());

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'designation' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'employee_code' => ['nullable', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
            'has_financial_access' => ['nullable', 'boolean'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', 'in:'.implode(',', UserManagementService::ASSIGNABLE_ROLES)],
        ]);

        try {
            $updated = $this->users->update($user, $validated, $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (RoleDoesNotExist) {
            return $this->error('Selected role is not configured for this organization. Run production master-data seeder.', 422);
        }

        return $this->success(new UserResource($updated));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->users->ensureSuperAdmin($request->user());

        try {
            $this->users->deactivate($user, $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'User deactivated');
    }

    public function reactivate(Request $request, User $user): JsonResponse
    {
        $this->users->ensureSuperAdmin($request->user());

        try {
            $updated = $this->users->reactivate($user, $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new UserResource($updated), 'User reactivated');
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->users->ensureSuperAdmin($request->user());

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        try {
            $this->users->resetPassword($user, $validated['password'], $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'Password reset successfully');
    }
}
