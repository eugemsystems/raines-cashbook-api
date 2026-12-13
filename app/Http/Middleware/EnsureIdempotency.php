<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * `idempotent` — makes a mutating request safe to retry (flaky mobile networks,
 * double-clicks, offline queues). Clients send `Idempotency-Key: <unique string>`:
 *
 *  - first request: runs normally, and (unless it was a 5xx) its response is stored for 24 h;
 *  - same key + same request again: the stored response is replayed with
 *    `Idempotency-Replayed: true` and the work is NOT done twice;
 *  - same key + a different request body/path: 422 `idempotency_key_reused`;
 *  - same key while the first is still running: 409 `idempotency_in_progress`.
 *
 * The header is optional — without it the request passes straight through — and
 * GET/HEAD/OPTIONS are never touched. Keys are scoped per user (or IP), so one
 * person's key can never replay another's response. Used on entry creation,
 * checkout and imports (docs/SAAS-BACKEND-PLAN.md §3).
 */
class EnsureIdempotency
{
    public const HEADER = 'Idempotency-Key';

    private const TTL_SECONDS = 86400;

    private const LOCK_SECONDS = 30;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get(self::HEADER);

        if ($key === null || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_\-:.]{8,128}$/', $key)) {
            return $this->error('invalid_idempotency_key', 'The Idempotency-Key must be 8 to 128 characters: letters, digits and _ - : .', 400);
        }

        $scope = $request->user()?->getAuthIdentifier() ?? $request->ip();
        $cacheKey = 'idempotency:'.hash('sha256', $scope.'|'.$request->method().'|'.$request->path().'|'.$key);
        $fingerprint = hash('sha256', $request->method().'|'.$request->fullUrl().'|'.$request->getContent().'|'.json_encode($request->allFiles() === [] ? [] : array_keys($request->allFiles())));

        $stored = Cache::get($cacheKey);

        if (is_array($stored)) {
            return $this->replay($stored, $fingerprint);
        }

        $lock = Cache::lock($cacheKey.':lock', self::LOCK_SECONDS);

        if (! $lock->get()) {
            return $this->error('idempotency_in_progress', 'A request with this Idempotency-Key is still being processed.', 409);
        }

        try {
            // Another worker may have finished between our first read and taking the lock.
            $stored = Cache::get($cacheKey);

            if (is_array($stored)) {
                return $this->replay($stored, $fingerprint);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                Cache::put($cacheKey, [
                    'fingerprint' => $fingerprint,
                    'status' => $response->getStatusCode(),
                    'content' => $response->getContent(),
                    'content_type' => $response->headers->get('Content-Type'),
                ], self::TTL_SECONDS);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $stored
     */
    private function replay(array $stored, string $fingerprint): Response
    {
        if (($stored['fingerprint'] ?? null) !== $fingerprint) {
            return $this->error('idempotency_key_reused', 'This Idempotency-Key was already used with a different request.', 422);
        }

        $response = response((string) ($stored['content'] ?? ''), (int) ($stored['status'] ?? 200));

        if (! empty($stored['content_type'])) {
            $response->headers->set('Content-Type', (string) $stored['content_type']);
        }

        $response->headers->set('Idempotency-Replayed', 'true');

        return $response;
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}
