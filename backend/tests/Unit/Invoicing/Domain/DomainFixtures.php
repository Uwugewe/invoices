<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Document\Enums\VatRate;
use App\Invoicing\Domain\Document\ValueObjects\Address;
use App\Invoicing\Domain\Document\ValueObjects\Currency;
use App\Invoicing\Domain\Document\ValueObjects\DocumentState;
use App\Invoicing\Domain\Document\ValueObjects\NewLine;
use App\Invoicing\Domain\Document\ValueObjects\Nip;
use App\Invoicing\Domain\Document\ValueObjects\Party;
use App\Invoicing\Domain\Document\ValueObjects\Quantity;
use App\Invoicing\Domain\Document\ValueObjects\UnitNetPrice;

trait DomainFixtures
{
    private function seller(): Party
    {
        return Party::of('Sprzedawca Sp. z o.o.', Nip::of('1234563218'), Address::of('ul. Prosta 1', '00-001', 'Warszawa'));
    }

    private function buyer(): Party
    {
        return Party::of('Nabywca S.A.', Nip::of('9876543210'), Address::of('ul. Krzywa 2', '30-002', 'Kraków'));
    }

    private function newLine(string $name, string $quantity, string $unitNetPrice, VatRate $vatRate = VatRate::Rate23): NewLine
    {
        return new NewLine($name, Quantity::of($quantity), UnitNetPrice::of($unitNetPrice), $vatRate);
    }

    private function invoiceState(NewLine ...$lines): DocumentState
    {
        return DocumentState::forNewInvoice($this->seller(), $this->buyer(), Currency::of('PLN'), array_values($lines));
    }
}
