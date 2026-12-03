<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;

/**
 * A calendar date without time or time zone (issue date, sale date), like the SQL `date` type.
 * Kept as an ISO string, so dates compare correctly as strings.
 */
final readonly class CalendarDate implements \Stringable
{
    private function __construct(public string $value) {}

    public static function of(string $value): self
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw InvariantViolation::invalidValue('date', sprintf('"%s" is not a valid date in the format YYYY-MM-DD.', $value));
        }

        return new self($value);
    }

    public function isBefore(self $other): bool
    {
        return $this->value < $other->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function year(): string
    {
        return substr($this->value, 0, 4);
    }

    public function month(): string
    {
        return substr($this->value, 5, 2);
    }

    /**
     * Numbering period, e.g. "2026-12".
     */
    public function period(): string
    {
        return substr($this->value, 0, 7);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
