<?php

declare(strict_types=1);

namespace App\Invoicing\Domain\Document\ValueObjects;

use App\Invoicing\Domain\Document\Enums\VatRate;

/**
 * Document totals with a breakdown per VAT rate.
 *
 * Totals are the sum of the (already rounded) line amounts, so the document always adds up
 * line by line. The alternative, computing VAT once per rate from the summed net amounts,
 * can differ by a few grosze; see docs/architecture.md.
 */
final readonly class DocumentTotals
{
    /**
     * @param  array<string, NetVatGross>  $byVatRate  keyed by VatRate value, ordered as VatRate::cases()
     */
    private function __construct(
        public NetVatGross $total,
        private array $byVatRate,
    ) {}

    /**
     * @param  iterable<LineItem>  $lines
     */
    public static function ofLines(iterable $lines): self
    {
        $byRate = [];

        foreach ($lines as $line) {
            $key = $line->vatRate->value;
            $byRate[$key] = ($byRate[$key] ?? NetVatGross::zero())->plus($line->amounts);
        }

        return self::fromRateMap($byRate);
    }

    /**
     * Difference (this - other) per VAT rate. Rates without a difference are left out.
     */
    public function minus(self $other): self
    {
        $difference = [];

        foreach (VatRate::cases() as $rate) {
            $delta = $this->forRate($rate)->minus($other->forRate($rate));

            if (! $delta->isZero()) {
                $difference[$rate->value] = $delta;
            }
        }

        return self::fromRateMap($difference);
    }

    public function forRate(VatRate $rate): NetVatGross
    {
        return $this->byVatRate[$rate->value] ?? NetVatGross::zero();
    }

    /**
     * @return list<VatRate>
     */
    public function rates(): array
    {
        return array_values(array_filter(
            VatRate::cases(),
            fn (VatRate $rate): bool => isset($this->byVatRate[$rate->value]),
        ));
    }

    public function isZero(): bool
    {
        foreach ($this->byVatRate as $amounts) {
            if (! $amounts->isZero()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, NetVatGross>  $byRate
     */
    private static function fromRateMap(array $byRate): self
    {
        $ordered = [];
        $total = NetVatGross::zero();

        foreach (VatRate::cases() as $rate) {
            if (isset($byRate[$rate->value])) {
                $ordered[$rate->value] = $byRate[$rate->value];
                $total = $total->plus($byRate[$rate->value]);
            }
        }

        return new self($total, $ordered);
    }
}
