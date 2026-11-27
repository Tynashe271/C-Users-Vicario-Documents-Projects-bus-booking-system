<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * A deeper health check than Laravel's built-in /up (which only confirms the app booted) — for an
 * external uptime monitor (Pingdom, UptimeRobot, etc.) to alert on a degraded dependency before it
 * becomes an outage. Public and unauthenticated, like /up, so no error detail is returned per
 * component — only ok/fail — to avoid leaking internals to an unauthenticated caller.
 */
class HealthController extends Controller
{
    public function check(): JsonResponse
    {
        $checks = [
            'database' => $this->safely(fn () => DB::select('select 1') !== null),
            'cache' => $this->safely(function (): bool {
                $key = 'health-check:'.Str::random(8);
                Cache::put($key, true, 5);
                $ok = Cache::get($key) === true;
                Cache::forget($key);

                return $ok;
            }),
            'queue' => $this->safely(fn () => Queue::size() !== null),
            'storage' => $this->safely(function (): bool {
                $path = 'health-checks/'.Str::random(8).'.txt';
                Storage::put($path, 'ok');
                $ok = Storage::exists($path);
                Storage::delete($path);

                return $ok;
            }),
        ];
        $healthy = ! in_array(false, $checks, true);

        return response()->json(['status' => $healthy ? 'ok' : 'degraded', 'checks' => $checks, 'checked_at' => now()->toIso8601String()], $healthy ? 200 : 503);
    }

    private function safely(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (Throwable) {
            return false;
        }
    }
}
