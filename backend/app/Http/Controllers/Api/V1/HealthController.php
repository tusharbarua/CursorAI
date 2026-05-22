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
        ];

        $healthy = collect($checks)->every(fn (array $check) => $check['status'] === 'ok');

        return response()->json([
            'success' => $healthy,
            'status' => $healthy ? 'healthy' : 'degraded',
            'service' => config('app.name'),
            'environment' => config('app.env'),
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
        } catch (\Throwable $e) {
            return ['status' => 'fail', 'message' => $e->getMessage()];
        }
    }

    protected function checkRedis(): array
    {
        try {
            Redis::connection()->ping();

            return ['status' => 'ok'];
        } catch (\Throwable $e) {
            return ['status' => 'fail', 'message' => $e->getMessage()];
        }
    }

    protected function checkCache(): array
    {
        try {
            Cache::put('health_check', true, 10);

            return ['status' => Cache::get('health_check') ? 'ok' : 'fail'];
        } catch (\Throwable $e) {
            return ['status' => 'fail', 'message' => $e->getMessage()];
        }
    }
}
