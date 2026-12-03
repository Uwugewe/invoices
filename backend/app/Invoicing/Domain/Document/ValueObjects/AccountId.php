<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Shared\UuidInput;

/**
 * Seller account that owns documents. Taken from the X-Account-Id header (simplification:
 * no authentication); numbering and search are scoped to it.
 */
final readonly class AccountId implements \Stringable
{
    private function __construct(public string $value) {}

    public static function of(string $value): self
    {
        $value = strtolower(trim($value));
        UuidInput::ensureValid($value, 'account_id');

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
