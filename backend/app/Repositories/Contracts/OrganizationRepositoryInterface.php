<?php

namespace App\Repositories\Contracts;

use App\Modules\Core\Models\Organization;
use Illuminate\Database\Eloquent\Collection;

interface OrganizationRepositoryInterface
{
    public function find(int $id): ?Organization;

    public function findBySlug(string $slug): ?Organization;

    public function all(): Collection;

    public function create(array $data): Organization;

    public function update(Organization $organization, array $data): Organization;
}
