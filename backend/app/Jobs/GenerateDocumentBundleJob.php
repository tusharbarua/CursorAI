<?php

namespace App\Jobs;

use App\Modules\Documents\Services\DocumentBundleService;
use App\Modules\Projects\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateDocumentBundleJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(
        public int $projectId,
        public int $organizationId,
        public int $userId,
        public string $bundleType,
        public string $jobToken,
    ) {}

    public function handle(DocumentBundleService $bundles): void
    {
        $project = Project::query()
            ->where('organization_id', $this->organizationId)
            ->findOrFail($this->projectId);

        $result = $bundles->generateBundle($project, $this->bundleType, $this->userId);

        Cache::put($this->statusKey(), array_merge($result, [
            'status' => 'completed',
            'completed_at' => now()->toIso8601String(),
        ]), now()->addHours(config('security.bundle_signed_url_hours', 24)));
    }

    public function failed(Throwable $exception): void
    {
        Cache::put($this->statusKey(), [
            'status' => 'failed',
            'error' => $exception->getMessage(),
        ], now()->addHours(2));

        Log::channel('jobs')->error('GenerateDocumentBundleJob failed', [
            'project_id' => $this->projectId,
            'organization_id' => $this->organizationId,
            'bundle_type' => $this->bundleType,
            'error' => $exception->getMessage(),
        ]);
    }

    public function statusKey(): string
    {
        return "doc_bundle_job:{$this->jobToken}";
    }
}
