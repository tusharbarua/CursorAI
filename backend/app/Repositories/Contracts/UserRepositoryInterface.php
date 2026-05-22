<?php

namespace App\Repositories\Contracts;

use App\Modules\Core\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function find(int $id): ?User;

    public function findByEmail(string $email): ?User;

    public function paginate(int $perPage = 25): LengthAwarePaginator;

    public function create(array $data): User;

    public function update(User $user, array $data): User;
}
