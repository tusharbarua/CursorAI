<?php

namespace App\Repositories\Eloquent;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Repositories\Contracts\ProjectRepositoryInterface;
use App\Support\ProjectExpenseAuthorization;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ProjectRepository implements ProjectRepositoryInterface
{
    public function find(int $id): ?Project
    {
        return Project::find($id);
    }

    public function findWithRelations(int $id, array $relations = []): ?Project
    {
        return Project::with($relations)->find($id);
    }

    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Project::with(['customer', 'projectManager', 'creator.roles']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['current_stage'])) {
            $query->where('current_stage', $filters['current_stage']);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (! empty($filters['created_by'])) {
            $query->where('created_by', (int) $filters['created_by']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('project_code', 'ilike', "%{$search}%");
            });
        }

        if (! empty($filters['expense_access']) && ($filters['expense_user'] ?? null) instanceof User) {
            ProjectExpenseAuthorization::scopeExpenseProjects(
                $query,
                $filters['expense_user'],
                (string) $filters['expense_access']
            );
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    public function create(array $data): Project
    {
        return Project::create($data);
    }

    public function update(Project $project, array $data): Project
    {
        $project->update($data);

        return $project->fresh();
    }

    public function getByStage(string $stage): Collection
    {
        return Project::where('current_stage', $stage)
            ->where('status', 'active')
            ->with('customer')
            ->get();
    }
}
