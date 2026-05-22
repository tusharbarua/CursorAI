<?php

namespace App\Repositories\Contracts;

use App\Modules\Projects\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ProjectRepositoryInterface
{
    public function find(int $id): ?Project;

    public function findWithRelations(int $id, array $relations = []): ?Project;

    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator;

    public function create(array $data): Project;

    public function update(Project $project, array $data): Project;

    public function getByStage(string $stage): Collection;
}
