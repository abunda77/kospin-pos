<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LogActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->record(
                $request,
                $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500,
                (int) ((microtime(true) - $startedAt) * 1000),
                $exception,
            );

            throw $exception;
        }

        $this->record($request, $response->getStatusCode(), (int) ((microtime(true) - $startedAt) * 1000));

        return $response;
    }

    protected function record(Request $request, int $statusCode, int $durationMs, ?Throwable $exception = null): void
    {
        if (! $this->shouldLog($request)) {
            return;
        }

        try {
            ActivityLog::create([
                'user_id' => $request->user()?->getAuthIdentifier(),
                'user_name' => $request->user()?->name,
                'method' => strtoupper($request->method()),
                'url' => $request->fullUrl(),
                'route_name' => $request->route()?->getName(),
                'status_code' => $statusCode,
                'ip_address' => (string) ($request->ip() ?? 'unknown'),
                'user_agent' => (string) $request->userAgent(),
                'referer' => (string) $request->headers->get('referer'),
                'duration_ms' => $durationMs,
                'error' => $exception ? $exception::class.': '.$exception->getMessage() : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $error) {
            report($error);   // logging tidak boleh menggagalkan request
        }
    }

    /** Request plumbing UI, health check, dan aset statis tidak perlu dicatat. */
    protected function shouldLog(Request $request): bool
    {
        if (! config('activity-log.enabled')) {
            return false;
        }

        if (in_array($request->method(), (array) config('activity-log.ignore_methods', []), true)) {
            return false;
        }

        foreach ((array) config('activity-log.ignore_paths', []) as $pattern) {
            if ($request->is($pattern)) {
                return false;
            }
        }

        return true;
    }
}
