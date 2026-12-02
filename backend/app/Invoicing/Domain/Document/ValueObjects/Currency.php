<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;

/**
 * ISO 4217 currency code. Simplification: no exchange rates. Polish law requires VAT in PLN
 * for foreign-currency invoices, which is out of scope here.
 */
final readonly class Currency implements \Stringable
{
    private function __construct(public string $code) {}

    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw InvariantViolation::invalidValue('currency', 'Currency must be a 3-letter ISO 4217 code.');
        }

        return new self($code);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
