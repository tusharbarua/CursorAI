<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\UserResource;
use App\Modules\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with('roles');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%");
            });
        }

        $paginator = $query->orderBy('name')->paginate($request->integer('per_page', 25));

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

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'phone' => 'nullable|string|max:20',
            'employee_code' => 'nullable|string|max:30',
            'roles' => 'required|array|min:1',
            'roles.*' => 'string|exists:roles,name',
            'has_financial_access' => 'boolean',
        ]);

        $user = User::create([
            'organization_id' => $request->user()->organization_id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'phone' => $validated['phone'] ?? null,
            'employee_code' => $validated['employee_code'] ?? null,
            'has_financial_access' => $validated['has_financial_access'] ?? false,
            'is_active' => true,
        ]);

        $user->syncRoles($validated['roles']);

        return $this->success(new UserResource($user->load('roles')), 'User created', 201);
    }

    public function show(User $user): JsonResponse
    {
        return $this->success(new UserResource($user->load('roles', 'permissions')));
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'has_financial_access' => 'boolean',
            'roles' => 'sometimes|array|min:1',
            'roles.*' => 'string|exists:roles,name',
        ]);

        $user->update(collect($validated)->except('roles')->all());

        if (isset($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        }

        return $this->success(new UserResource($user->fresh(['roles'])));
    }

    public function destroy(User $user): JsonResponse
    {
        if ($user->id === auth()->id()) {
            return $this->error('You cannot delete your own account', 422);
        }

        $user->delete();

        return $this->success(null, 'User deactivated');
    }
}
