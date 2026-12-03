<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requests that create documents must carry an Idempotency-Key. The request hash lets us
 * recognise a key reused for a different request (method, path and body must be identical).
 */
final class RequireIdempotencyKey
{
    public const string KEY = 'idempotency_key';

    public const string REQUEST_HASH = 'idempotency_request_hash';

    private const int MAX_LENGTH = 255;

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if ($key === '' || mb_strlen($key) > self::MAX_LENGTH) {
            return response()->json([
                'message' => sprintf('The Idempotency-Key header is required (1–%d characters).', self::MAX_LENGTH),
                'code' => 'missing_idempotency_key',
            ], 400);
        }

        $request->attributes->set(self::KEY, $key);
        $request->attributes->set(
            self::REQUEST_HASH,
            hash('sha256', $request->method().' '.$request->path()."\n".$request->getContent()),
        );

        return $next($request);
    }
}
