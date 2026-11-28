<?php

namespace App\Services;

use App\Models\PlatformResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Reports unexpected exceptions to a configured external error-monitoring service (Sentry-style —
 * any provider that accepts a JSON POST works). Registered against the exception handler's
 * report() hook in bootstrap/app.php. Two safety properties matter more than the integration
 * itself: this must never throw (a failure here must never mask or replace the original
 * exception), and it must never forward routine, expected rejections (validation failures, 404s,
 * permission denials — the app's normal abort_if/abort_unless flow) as if they were incidents.
 */
class ErrorMonitoringService
{
    /** @param array<string, mixed> $context */
    public function report(Throwable $exception, array $context = []): void
    {
        try {
            if ($this->isExpected($exception)) {
                return;
            }
            $config = config('integrations.error_monitoring');
            $status = 'skipped';
            if (filled($config['url'] ?? null)) {
                try {
                    Http::withToken((string) ($config['token'] ?? ''))->timeout(5)->post($config['url'], [
                        'message' => $exception->getMessage(),
                        'exception' => $exception::class,
                        'file' => $exception->getFile(),
                        'line' => $exception->getLine(),
                        'trace' => collect($exception->getTrace())->take(10)->toArray(),
                        'environment' => config('app.env'),
                        'context' => $context,
                        'reported_at' => now()->toIso8601String(),
                    ])->throw();
                    $status = 'sent';
                } catch (Throwable) {
                    $status = 'failed';
                }
            }
            $emailed = $this->emailAlert($exception, $config);
            (new PlatformResource)->useModule('integration_logs')->fill([
                'code' => 'error:'.now()->format('YmdHis').':'.Str::random(8), 'name' => 'Error monitoring: '.$exception::class, 'status' => $status,
                'data' => ['type' => 'error_monitoring', 'message' => $exception->getMessage(), 'file' => $exception->getFile(), 'line' => $exception->getLine(), 'emailed' => $emailed],
            ])->save();
        } catch (Throwable) {
            // Monitoring must never itself break the app or mask the original exception.
        }
    }

    /**
     * Emails the configured address once per distinct error (class + location) per throttle
     * window, so a failure repeating on every request does not flood the inbox. Sent synchronously:
     * the queue itself may be what is broken.
     *
     * @param  array<string, mixed>  $config
     */
    private function emailAlert(Throwable $exception, array $config): bool
    {
        $recipient = $config['alert_email'] ?? null;
        if (blank($recipient)) {
            return false;
        }
        $key = 'error-alert:'.sha1($exception::class.'|'.$exception->getFile().'|'.$exception->getLine());
        if (! Cache::add($key, true, now()->addMinutes(max(1, (int) ($config['alert_throttle_minutes'] ?? 15))))) {
            return false;
        }

        try {
            $body = implode("\n", [
                'An unexpected error happened on '.config('app.url').' ('.config('app.env').').',
                '',
                'Error: '.$exception::class,
                'Message: '.$exception->getMessage(),
                'Location: '.$exception->getFile().':'.$exception->getLine(),
                'Time: '.now()->timezone('Africa/Harare')->toDateTimeString().' (Harare)',
                '',
                'Repeats of this error are not emailed again for '.($config['alert_throttle_minutes'] ?? 15).' minutes. Check the app logs for details.',
            ]);
            Mail::raw($body, fn ($message) => $message->to($recipient)->subject('['.config('app.name').'] Error: '.Str::limit($exception->getMessage() ?: $exception::class, 80)));

            return true;
        } catch (Throwable) {
            Cache::forget($key); // let the next occurrence try again

            return false;
        }
    }

    private function isExpected(Throwable $exception): bool
    {
        return $exception instanceof ValidationException
            || $exception instanceof AuthenticationException
            || $exception instanceof AuthorizationException
            || $exception instanceof ModelNotFoundException
            || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500);
    }
}
