<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\NetVatGross;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LineCalculationTest extends TestCase
{
    use DomainFixtures;

    /**
     * @return iterable<string, array{string, string, VatRate, string, string, string}>
     */
    public static function lines(): iterable
    {
        yield 'business example' => ['10', '100.00', VatRate::Rate23, '1000.00', '230.00', '1230.00'];
        yield 'VAT rounded down' => ['3', '0.33', VatRate::Rate23, '0.99', '0.23', '1.22'];          // 0.2277
        yield 'net rounded half up' => ['1.5', '10.01', VatRate::Rate23, '15.02', '3.45', '18.47'];  // 15.015, 3.4546
        yield 'VAT exactly half grosz' => ['1', '0.50', VatRate::Rate5, '0.50', '0.03', '0.53'];     // 0.025
        yield 'VAT below half grosz' => ['1', '0.02', VatRate::Rate23, '0.02', '0.00', '0.02'];      // 0.0046
        yield 'fractional quantity' => ['0.25', '120.00', VatRate::Rate8, '30.00', '2.40', '32.40'];
        yield 'exempt' => ['2', '50.00', VatRate::Exempt, '100.00', '0.00', '100.00'];
        yield 'not subject' => ['1', '99.99', VatRate::NotSubject, '99.99', '0.00', '99.99'];
        yield 'free item' => ['5', '0', VatRate::Rate23, '0.00', '0.00', '0.00'];
    }

    #[Test]
    #[DataProvider('lines')]
    public function it_calculates_line_amounts(string $quantity, string $price, VatRate $rate, string $net, string $vat, string $gross): void
    {
        $amounts = NetVatGross::forLine(Quantity::of($quantity), UnitNetPrice::of($price), $rate);

        self::assertSame($net, $amounts->net->toString());
        self::assertSame($vat, $amounts->vat->toString());
        self::assertSame($gross, $amounts->gross->toString());
    }

    #[Test]
    public function document_totals_are_the_sum_of_rounded_lines(): void
    {
        // Each line: 0.03 x 23% = 0.0069 -> 0.01. Summed per line: 0.03.
        // (Computing VAT once from the summed net, 0.09 x 23% = 0.0207 -> 0.02, would differ.)
        $state = $this->invoiceState(
            $this->newLine('A', '1', '0.03'),
            $this->newLine('B', '1', '0.03'),
            $this->newLine('C', '1', '0.03'),
        );

        self::assertSame('0.09', $state->totals->total->net->toString());
        self::assertSame('0.03', $state->totals->total->vat->toString());
        self::assertSame('0.12', $state->totals->total->gross->toString());
    }

    #[Test]
    public function document_totals_are_broken_down_by_vat_rate(): void
    {
        $state = $this->invoiceState(
            $this->newLine('Usługa', '2', '100.00', VatRate::Rate23),
            $this->newLine('Książka', '1', '50.00', VatRate::Rate5),
            $this->newLine('Szkolenie', '1', '300.00', VatRate::Exempt),
            $this->newLine('Abonament', '1', '10.00', VatRate::Rate23),
        );

        self::assertSame([VatRate::Rate23, VatRate::Rate5, VatRate::Exempt], $state->totals->rates());
        self::assertSame('210.00', $state->totals->forRate(VatRate::Rate23)->net->toString());
        self::assertSame('48.30', $state->totals->forRate(VatRate::Rate23)->vat->toString());
        self::assertSame('2.50', $state->totals->forRate(VatRate::Rate5)->vat->toString());
        self::assertSame('300.00', $state->totals->forRate(VatRate::Exempt)->gross->toString());

        self::assertSame('560.00', $state->totals->total->net->toString());
        self::assertSame('50.80', $state->totals->total->vat->toString());
        self::assertSame('610.80', $state->totals->total->gross->toString());
    }

    #[Test]
    public function new_invoice_lines_get_consecutive_positions(): void
    {
        $state = $this->invoiceState($this->newLine('A', '1', '1.00'), $this->newLine('B', '1', '2.00'));

        self::assertSame([1, 2], array_keys($state->lines));
        self::assertSame(3, $state->nextPosition);
    }
}
