<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;

/**
 * Polish tax identification number (NIP): 10 digits with a mod-11 checksum.
 * Accepts separators ("123-456-32-18") and stores digits only.
 */
final readonly class Nip implements \Stringable
{
    private const array WEIGHTS = [6, 5, 7, 2, 3, 4, 5, 6, 7];

    private function __construct(public string $value) {}

    public static function of(string $value): self
    {
        $digits = preg_replace('/[\s-]/', '', trim($value)) ?? '';

        if (preg_match('/^\d{10}$/', $digits) !== 1 || ! self::hasValidChecksum($digits)) {
            throw InvariantViolation::invalidValue('nip', sprintf('"%s" is not a valid NIP.', $value));
        }

        return new self($digits);
    }

    private static function hasValidChecksum(string $digits): bool
    {
        $sum = 0;

        foreach (self::WEIGHTS as $i => $weight) {
            $sum += (int) $digits[$i] * $weight;
        }

        $checksum = $sum % 11;

        return $checksum !== 10 && $checksum === (int) $digits[9];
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
