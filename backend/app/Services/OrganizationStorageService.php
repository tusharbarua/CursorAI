<?php

namespace App\Services;

use App\Modules\Core\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class OrganizationStorageService
{
    public function quotaBytes(Organization $organization): int
    {
        return (int) ($organization->storage_quota_bytes ?: config('security.default_storage_quota_bytes'));
    }

    public function usedBytes(Organization $organization): int
    {
        return (int) $organization->storage_used_bytes;
    }

    public function remainingBytes(Organization $organization): int
    {
        return max(0, $this->quotaBytes($organization) - $this->usedBytes($organization));
    }

    public function assertCanStore(Organization $organization, int $bytes): void
    {
        if ($bytes > $this->remainingBytes($organization)) {
            throw new RuntimeException('Organization storage quota exceeded.');
        }
    }

    public function incrementUsage(int $organizationId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        Organization::query()
            ->whereKey($organizationId)
            ->update([
                'storage_used_bytes' => DB::raw("storage_used_bytes + {$bytes}"),
            ]);
    }

    public function decrementUsage(int $organizationId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        Organization::query()
            ->whereKey($organizationId)
            ->update([
                'storage_used_bytes' => DB::raw('GREATEST(0, storage_used_bytes - '.(int) $bytes.')'),
            ]);
    }

    public function usageSummary(Organization $organization): array
    {
        $quota = $this->quotaBytes($organization);
        $used = $this->usedBytes($organization);

        return [
            'quota_bytes' => $quota,
            'used_bytes' => $used,
            'remaining_bytes' => max(0, $quota - $used),
            'usage_percent' => $quota > 0 ? round(($used / $quota) * 100, 2) : 0,
        ];
    }

    public function verifyIntegrity(string $disk, string $path, string $expectedHash): bool
    {
        if (! Storage::disk($disk)->exists($path)) {
            return false;
        }

        $contents = Storage::disk($disk)->get($path);

        return hash('sha256', $contents) === $expectedHash;
    }
}
