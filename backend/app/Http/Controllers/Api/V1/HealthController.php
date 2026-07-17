<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController extends ApiController
{
    public function health(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'cache' => $this->checkCache(),
            'storage' => $this->checkStorage(),
        ];

        $healthy = collect($checks)->every(fn (array $check) => $check['status'] === 'ok');

        return response()->json([
            'success' => $healthy,
            'status' => $healthy ? 'healthy' : 'degraded',
            'service' => config('app.name'),
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    public function queueStatus(): JsonResponse
    {
        $connection = config('queue.default');
        $size = null;

        try {
            if ($connection === 'redis') {
                $size = Redis::connection()->llen('queues:default');
            }

            $failedJobs = DB::getSchemaBuilder()->hasTable('failed_jobs')
                ? DB::table('failed_jobs')->count()
                : 0;
        } catch (\Throwable) {
            $size = null;
            $failedJobs = null;
        }

        return $this->success([
            'connection' => $connection,
            'pending_jobs' => $size,
            'failed_jobs' => $failedJobs ?? 0,
        ]);
    }

    protected function checkDatabase(): array
    {
        try {
            DB::select('SELECT 1');

            return ['status' => 'ok'];
        } catch (\Throwable) {
            return ['status' => 'fail'];
        }
    }

    protected function checkRedis(): array
    {
        try {
            Redis::connection()->ping();

            return ['status' => 'ok'];
        } catch (\Throwable) {
            return ['status' => 'fail'];
        }
    }

    protected function checkCache(): array
    {
        try {
            Cache::put('health_check', true, 10);

            return ['status' => Cache::get('health_check') ? 'ok' : 'fail'];
        } catch (\Throwable) {
            return ['status' => 'fail'];
        }
    }

    protected function checkStorage(): array
    {
        $publicLink = public_path('storage');
        $publicDisk = storage_path('app/public');
        $privateDisk = storage_path('app/private');

        if (! is_link($publicLink)) {
            return [
                'status' => 'fail',
                'detail' => 'public/storage symlink missing (rebuild API image)',
            ];
        }

        if (! is_dir($publicDisk) || ! is_dir($privateDisk)) {
            return [
                'status' => 'fail',
                'detail' => 'persistent storage/app mount incomplete',
            ];
        }

        $probe = $publicDisk.DIRECTORY_SEPARATOR.'.health-write-'.getmypid();
        try {
            if (@file_put_contents($probe, 'ok') === false) {
                return [
                    'status' => 'fail',
                    'detail' => 'storage/app/public not writable',
                ];
            }
            @unlink($probe);
        } catch (\Throwable) {
            @unlink($probe);

            return [
                'status' => 'fail',
                'detail' => 'storage/app/public not writable',
            ];
        }

        return [
            'status' => 'ok',
            'public_link' => readlink($publicLink) ?: null,
        ];
    }
}
