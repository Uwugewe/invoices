<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Shared\DecimalInput;
use Brick\Math\BigDecimal;

/**
 * Line quantity: strictly positive, up to 4 decimal places (e.g. 1.5 kg, 0.25 h).
 */
final readonly class Quantity implements \Stringable
{
    public const int SCALE = 4;

    public const string MAX = '999999999.9999';

    private function __construct(private BigDecimal $value) {}

    public static function of(string $value): self
    {
        $decimal = DecimalInput::parse($value, 'quantity');

        if ($decimal->getScale() > self::SCALE) {
            throw InvariantViolation::invalidValue('quantity', sprintf('Quantity can have at most %d decimal places.', self::SCALE));
        }

        if (! $decimal->isPositive()) {
            throw InvariantViolation::invalidValue('quantity', 'Quantity must be greater than zero.');
        }

        if ($decimal->isGreaterThan(self::MAX)) {
            throw InvariantViolation::invalidValue('quantity', sprintf('Quantity must not exceed %s.', self::MAX));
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

    /**
     * Without insignificant zeros: "8", "1.5".
     */
    public function toString(): string
    {
        return $this->value->strippedOfTrailingZeros()->toString();
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
