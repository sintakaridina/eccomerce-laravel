<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestContextMiddleware
{
    private const SENSITIVE_KEYS = ['password', 'token', 'refresh_token', 'authorization', 'secret'];

    public function handle(Request $request, Closure $next): Response
    {
        $traceId = $request->header('X-Request-ID') ?: (string) Str::uuid();
        $request->attributes->set('trace_id', $traceId);
        $start = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Request-ID', $traceId);
        $response->headers->set('X-Trace-ID', $traceId);

        Log::info('http_request', [
            'trace_id' => $traceId,
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'status' => $response->getStatusCode(),
            'latency_ms' => (int) round((microtime(true) - $start) * 1000),
            'user_id' => $request->attributes->get('auth_user_id'),
        ]);

        return $response;
    }

    /**
     * Redacts sensitive keys from structured log contexts.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function redact(array $context): array
    {
        $out = [];
        foreach ($context as $k => $v) {
            if (in_array(strtolower((string) $k), self::SENSITIVE_KEYS, true)) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
