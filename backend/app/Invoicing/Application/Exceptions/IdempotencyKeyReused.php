<?php

declare(strict_types=1);

namespace App\Invoicing\Application\Exceptions;

/**
 * The same Idempotency-Key came with a different request. The HTTP layer maps it to 422.
 */
final class IdempotencyKeyReused extends \RuntimeException
{
    public static function forKey(string $key): self
    {
        return new self(sprintf(
            'The Idempotency-Key "%s" was already used for a different request. Use a new key for a new request.',
            $key,
        ));
    }
}
