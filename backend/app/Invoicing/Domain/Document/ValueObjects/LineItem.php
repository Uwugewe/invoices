<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Shared\Text;

/**
 * An invoice line. The position is a stable identifier across the whole correction chain:
 * corrections refer to lines by position, and positions of removed lines are never reused.
 */
final readonly class LineItem
{
    public const int NAME_MAX_LENGTH = 512;

    public const string MAX_GROSS = '999999999999.99';

    public string $name;

    public NetVatGross $amounts;

    private function __construct(
        public int $position,
        string $name,
        public Quantity $quantity,
        public UnitNetPrice $unitNetPrice,
        public VatRate $vatRate,
    ) {
        if ($position < 1) {
            throw InvariantViolation::invalidValue('line.position', 'Line position must be a positive integer.');
        }

        $this->name = Text::required($name, 'line.name', self::NAME_MAX_LENGTH);
        $this->amounts = NetVatGross::forLine($quantity, $unitNetPrice, $vatRate);

        if ($this->amounts->gross->isGreaterThan(Amount::of(self::MAX_GROSS))) {
            throw InvariantViolation::invalidValue('line', sprintf('Line gross value must not exceed %s.', self::MAX_GROSS));
        }
    }

    public static function fromPersistence(int $position, string $name, Quantity $quantity, UnitNetPrice $unitNetPrice, VatRate $vatRate): self
    {
        return new self($position, $name, $quantity, $unitNetPrice, $vatRate);
    }

    public static function fromNewLine(int $position, NewLine $line): self
    {
        return new self($position, $line->name, $line->quantity, $line->unitNetPrice, $line->vatRate);
    }

    public function with(
        ?string $name = null,
        ?Quantity $quantity = null,
        ?UnitNetPrice $unitNetPrice = null,
        ?VatRate $vatRate = null,
    ): self {
        return new self(
            $this->position,
            $name ?? $this->name,
            $quantity ?? $this->quantity,
            $unitNetPrice ?? $this->unitNetPrice,
            $vatRate ?? $this->vatRate,
        );
    }

    public function hasSameContentAs(self $other): bool
    {
        return $this->position === $other->position
            && $this->name === $other->name
            && $this->quantity->equals($other->quantity)
            && $this->unitNetPrice->equals($other->unitNetPrice)
            && $this->vatRate === $other->vatRate;
    }
}
