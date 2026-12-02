<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Shared\DecimalInput;
use Brick\Math\BigDecimal;

/**
 * Net unit price: non-negative (0 allowed for free items), up to 2 decimal places.
 */
final readonly class UnitNetPrice implements \Stringable
{
    public const int SCALE = 2;

    public const string MAX = '999999999.99';

    private function __construct(private BigDecimal $value) {}

    public static function of(string $value): self
    {
        $decimal = DecimalInput::parse($value, 'unit_net_price');

        if ($decimal->getScale() > self::SCALE) {
            throw InvariantViolation::invalidValue('unit_net_price', sprintf('Unit net price can have at most %d decimal places.', self::SCALE));
        }

        if ($decimal->isNegative()) {
            throw InvariantViolation::invalidValue('unit_net_price', 'Unit net price must not be negative.');
        }

        if ($decimal->isGreaterThan(self::MAX)) {
            throw InvariantViolation::invalidValue('unit_net_price', sprintf('Unit net price must not exceed %s.', self::MAX));
        }

        return new self($decimal->toScale(self::SCALE));
    }

    public function toDecimal(): BigDecimal
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value->isEqualTo($other->value);
    }

    public function toString(): string
    {
        return $this->value->toString();
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
