<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Shared\Text;

/**
 * Document number shown to people, e.g. FV/2026/12/000124 (not the database id).
 */
final readonly class DocumentNumber implements \Stringable
{
    public const int MAX_LENGTH = 64;

    private function __construct(public string $value) {}

    /**
     * Rehydration of a stored number.
     */
    public static function of(string $value): self
    {
        return new self(Text::required($value, 'number', self::MAX_LENGTH));
    }

    /**
     * Number in a monthly series: {prefix}/{year}/{month}/{sequence padded to 6 digits}.
     * The sequence comes from the numbering counter (infrastructure).
     */
    public static function inSeries(DocumentType $type, CalendarDate $issueDate, int $sequence): self
    {
        if ($sequence < 1) {
            throw InvariantViolation::invalidValue('number', 'Sequence number must be positive.');
        }

        return new self(sprintf('%s/%s/%s/%06d', $type->seriesPrefix(), $issueDate->year(), $issueDate->month(), $sequence));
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
