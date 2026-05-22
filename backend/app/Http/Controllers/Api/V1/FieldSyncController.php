<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class FieldSyncController extends ApiController
{
    public function uploadPhotos(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer'],
            'client_upload_id' => ['required', 'string', 'max:100'],
            'photos' => ['required', 'array', 'min:1', 'max:20'],
            'photos.*' => ['file', 'image', 'max:10240'],
            'captured_at' => ['nullable', 'date'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);

        $syncToken = (string) Str::uuid();

        Cache::put("field_sync:{$syncToken}", [
            'organization_id' => $request->user()->organization_id,
            'user_id' => $request->user()->id,
            'project_id' => $validated['project_id'],
            'client_upload_id' => $validated['client_upload_id'],
            'photo_count' => count($validated['photos']),
            'status' => 'queued',
            'captured_at' => $validated['captured_at'] ?? now()->toIso8601String(),
            'device_id' => $validated['device_id'] ?? null,
        ], now()->addDays(7));

        return $this->accepted([
            'sync_token' => $syncToken,
            'client_upload_id' => $validated['client_upload_id'],
            'status' => 'queued',
            'conflict_strategy' => 'server_wins',
        ], 'Offline upload accepted for background processing.');
    }

    public function syncStatus(Request $request, string $token): JsonResponse
    {
        $payload = Cache::get("field_sync:{$token}");

        if (! $payload || ($payload['organization_id'] ?? null) !== $request->user()->organization_id) {
            return $this->error('Sync token not found.', 404);
        }

        return $this->success([
            'sync_token' => $token,
            'status' => $payload['status'] ?? 'unknown',
            'client_upload_id' => $payload['client_upload_id'] ?? null,
            'conflicts' => $payload['conflicts'] ?? [],
        ]);
    }

    public function syncConflicts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'since' => ['nullable', 'date'],
            'project_id' => ['nullable', 'integer'],
        ]);

        return $this->success([
            'conflicts' => [],
            'strategy' => 'server_wins',
            'since' => $validated['since'] ?? null,
            'project_id' => $validated['project_id'] ?? null,
        ]);
    }
}
