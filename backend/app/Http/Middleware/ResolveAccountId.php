<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\InvariantViolation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the seller account from the X-Account-Id header (simplification: no authentication,
 * see docs/schema.md). In production an authentication middleware would set it instead.
 */
final class ResolveAccountId
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = trim((string) $request->header('X-Account-Id'));

        if ($header === '') {
            return response()->json(['message' => 'The X-Account-Id header is required.', 'code' => 'missing_account_id'], 400);
        }

        try {
            $accountId = AccountId::of($header);
        } catch (InvariantViolation) {
            return response()->json(['message' => 'The X-Account-Id header must be a UUID.', 'code' => 'invalid_account_id'], 400);
        }

        $request->attributes->set(AccountId::class, $accountId);

        return $next($request);
    }
}
