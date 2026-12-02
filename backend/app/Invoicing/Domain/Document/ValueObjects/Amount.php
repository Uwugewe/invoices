<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\InvariantViolation;
use App\Invoicing\Domain\Shared\DecimalInput;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Monetary amount in the document currency, always kept at 2 decimal places.
 * May be negative (differences on corrections). The currency lives on the document,
 * because every amount of a document shares it.
 */
final readonly class Amount implements \Stringable
{
    public const int SCALE = 2;

    private function __construct(private BigDecimal $value) {}

    public static function zero(): self
    {
        return new self(BigDecimal::zero()->toScale(self::SCALE));
    }

    /**
     * Exact construction (e.g. rehydration). Rejects values with more than 2 decimal places.
     */
    public static function of(string $value): self
    {
        $decimal = DecimalInput::parse($value, 'amount');

        if ($decimal->getScale() > self::SCALE) {
            throw InvariantViolation::invalidValue('amount', 'Amount can have at most 2 decimal places.');
        }

        return new self($decimal->toScale(self::SCALE));
    }

    /**
     * Rounds a computed value to 2 decimal places, half away from zero (0.005 -> 0.01, -0.005 -> -0.01).
     */
    public static function roundedFrom(BigDecimal $value): self
    {
        return new self($value->toScale(self::SCALE, RoundingMode::HalfUp));
    }

    public function plus(self $other): self
    {
        return new self($this->value->plus($other->value));
    }

    public function minus(self $other): self
    {
        return new self($this->value->minus($other->value));
    }

    public function negated(): self
    {
        return new self($this->value->negated());
    }

    public function isZero(): bool
    {
        return $this->value->isZero();
    }

    public function isPositive(): bool
    {
        return $this->value->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->value->isNegative();
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->value->isGreaterThan($other->value);
    }

    public function equals(self $other): bool
    {
        return $this->value->isEqualTo($other->value);
    }

    public function toDecimal(): BigDecimal
    {
        return $this->value;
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
