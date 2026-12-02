<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\Nip;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;
use App\Invoicing\Domain\InvariantViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ValueObjectsTest extends TestCase
{
    use DomainFixtures;

    #[Test]
    #[TestWith(['1234563218', '1234563218'])]
    #[TestWith(['123-456-32-18', '1234563218'])]
    #[TestWith([' 987 654 32 10 ', '9876543210'])]
    public function it_accepts_valid_nip(string $input, string $expected): void
    {
        self::assertSame($expected, Nip::of($input)->value);
    }

    #[Test]
    #[TestWith(['1234563219'])] // wrong check digit
    #[TestWith(['1234567890'])] // checksum = 10, never valid
    #[TestWith(['123456321'])] // too short
    #[TestWith(['12345632180'])] // too long
    #[TestWith(['abcdefghij'])]
    #[TestWith([''])]
    public function it_rejects_invalid_nip(string $input): void
    {
        $this->expectException(InvariantViolation::class);

        Nip::of($input);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidQuantities(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'too many decimals' => ['1.23456'];
        yield 'exponent' => ['1e3'];
        yield 'comma separator' => ['1,5'];
        yield 'empty' => [''];
        yield 'too large' => ['1000000000'];
    }

    #[Test]
    #[DataProvider('invalidQuantities')]
    public function it_rejects_invalid_quantity(string $input): void
    {
        $this->expectException(InvariantViolation::class);

        Quantity::of($input);
    }

    #[Test]
    public function quantity_is_printed_without_insignificant_zeros(): void
    {
        self::assertSame('8', Quantity::of('8.0000')->toString());
        self::assertSame('1.5', Quantity::of('1.50')->toString());
        self::assertTrue(Quantity::of('8')->equals(Quantity::of('8.000')));
    }

    #[Test]
    #[TestWith(['-0.01'])]
    #[TestWith(['10.999'])]
    #[TestWith(['1000000000.00'])]
    public function it_rejects_invalid_unit_price(string $input): void
    {
        $this->expectException(InvariantViolation::class);

        UnitNetPrice::of($input);
    }

    #[Test]
    public function unit_price_is_normalised_to_two_decimals(): void
    {
        self::assertSame('0.00', UnitNetPrice::of('0')->toString());
        self::assertSame('90.50', UnitNetPrice::of('90.5')->toString());
    }

    #[Test]
    public function polish_address_requires_valid_postal_code(): void
    {
        self::assertSame('00-950', Address::of('ul. Prosta 1', '00-950', 'Warszawa')->postalCode);
        self::assertSame('10115', Address::of('Hauptstraße 1', '10115', 'Berlin', 'de')->postalCode);

        $this->expectException(InvariantViolation::class);
        Address::of('ul. Prosta 1', '00950', 'Warszawa');
    }

    #[Test]
    public function text_fields_are_normalised(): void
    {
        $address = Address::of("  ul.   Długa\t5 ", '00-001', ' Gdańsk ');

        self::assertSame('ul. Długa 5', $address->street);
        self::assertSame('Gdańsk', $address->city);
    }

    #[Test]
    public function currency_code_is_validated(): void
    {
        self::assertSame('EUR', Currency::of('eur')->code);

        $this->expectException(InvariantViolation::class);
        Currency::of('EURO');
    }

    #[Test]
    public function invoice_requires_at_least_one_line(): void
    {
        try {
            DocumentState::forNewInvoice($this->seller(), $this->buyer(), Currency::of('PLN'), []);
            self::fail('Expected InvariantViolation.');
        } catch (InvariantViolation $e) {
            self::assertSame('invoice_without_lines', $e->errorCode);
        }
    }
}
