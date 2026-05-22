<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Jobs\GenerateDocumentBundleJob;
use App\Modules\Documents\Services\DocumentBundleService;
use App\Modules\Documents\Services\DocumentNotificationService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentBundleController extends ApiController
{
    public function __construct(
        protected DocumentBundleService $bundles,
        protected DocumentNotificationService $notifications,
    ) {}

    public function generate(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:handover,net_metering,engineering,warranty,client_delivery'],
            'async' => ['nullable', 'boolean'],
        ]);

        $async = $validated['async'] ?? true;

        if ($async) {
            $jobToken = (string) Str::uuid();

            Cache::put("doc_bundle_job:{$jobToken}", [
                'status' => 'queued',
                'project_id' => $project->id,
                'bundle_type' => $validated['type'],
            ], now()->addHours(2));

            GenerateDocumentBundleJob::dispatch(
                $project->id,
                $project->organization_id,
                (int) $request->user()->id,
                $validated['type'],
                $jobToken,
            );

            return $this->accepted([
                'job_token' => $jobToken,
                'status' => 'queued',
                'bundle_type' => $validated['type'],
            ], 'Document bundle generation queued.');
        }

        try {
            $result = $this->bundles->generateBundle(
                $project,
                $validated['type'],
                (int) $request->user()->id
            );
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        $this->notifications->notifyBundleReady(
            $project,
            (int) $request->user()->id,
            $validated['type'],
            $result['token']
        );

        return $this->created($result);
    }

    public function status(Request $request, Project $project, string $jobToken): JsonResponse
    {
        $payload = Cache::get("doc_bundle_job:{$jobToken}");

        if (! $payload || ($payload['project_id'] ?? null) !== $project->id) {
            return $this->error('Bundle job not found.', 404);
        }

        return $this->success($payload);
    }

    public function download(Request $request, Project $project, string $token): StreamedResponse|JsonResponse
    {
        $bundle = $this->bundles->resolveDownload($token, (int) $request->user()->organization_id);

        if (! $bundle || ($bundle['project_id'] ?? null) !== $project->id) {
            return $this->error('Bundle not found or expired.', 404);
        }

        if (! Storage::disk($bundle['disk'])->exists($bundle['path'])) {
            return $this->error('Bundle file not found.', 404);
        }

        return Storage::disk($bundle['disk'])->download($bundle['path'], $bundle['filename']);
    }
}
