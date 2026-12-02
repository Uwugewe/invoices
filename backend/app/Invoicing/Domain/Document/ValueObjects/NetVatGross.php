<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Document\Enums\VatRate;

/**
 * Net / VAT / gross triple. Used for a line, a VAT-rate group, document totals and differences.
 * Gross is always derived as net + VAT, so the three values can never disagree.
 */
final readonly class NetVatGross
{
    public Amount $gross;

    private function __construct(
        public Amount $net,
        public Amount $vat,
    ) {
        $this->gross = $net->plus($vat);
    }

    public static function of(Amount $net, Amount $vat): self
    {
        return new self($net, $vat);
    }

    public static function zero(): self
    {
        return new self(Amount::zero(), Amount::zero());
    }

    /**
     * Line calculation rules (documented in docs/architecture.md):
     *   net   = round(quantity x unit net price, 2)
     *   VAT   = round(net x rate / 100, 2)
     *   gross = net + VAT
     * Rounding: half away from zero.
     */
    public static function forLine(Quantity $quantity, UnitNetPrice $unitNetPrice, VatRate $vatRate): self
    {
        $net = Amount::roundedFrom($quantity->toDecimal()->multipliedBy($unitNetPrice->toDecimal()));
        $vat = Amount::roundedFrom($net->toDecimal()->multipliedBy($vatRate->percent())->withPointMovedLeft(2));

        return new self($net, $vat);
    }

    public function plus(self $other): self
    {
        return new self($this->net->plus($other->net), $this->vat->plus($other->vat));
    }

    public function minus(self $other): self
    {
        return new self($this->net->minus($other->net), $this->vat->minus($other->vat));
    }

    public function isZero(): bool
    {
        return $this->net->isZero() && $this->vat->isZero();
    }

    public function equals(self $other): bool
    {
        return $this->net->equals($other->net) && $this->vat->equals($other->vat);
    }
}
