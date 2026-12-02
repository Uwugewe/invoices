<?php

declare(strict_types=1);

namespace App\Invoicing\Domain;

/**
 * A business rule was violated. The HTTP layer maps it to 422 with a machine-readable code.
 */
final class InvariantViolation extends \DomainException
{
    private function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }

    public static function invalidValue(string $field, string $message): self
    {
        return new self('invalid_value', $message, $field);
    }

    public static function rule(string $errorCode, string $message, ?string $field = null): self
    {
        return new self($errorCode, $message, $field);
    }
}
