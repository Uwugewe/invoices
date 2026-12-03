<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Domain;

use App\Invoicing\Domain\Document\Enums\DocumentType;
use App\Invoicing\Domain\Document\ValueObjects\AccountId;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\Document\ValueObjects\DocumentNumber;
use App\Invoicing\Domain\InvariantViolation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IdentifiersAndDatesTest extends TestCase
{
    #[Test]
    public function calendar_date_accepts_real_iso_dates(): void
    {
        $date = CalendarDate::of('2026-12-02');

        self::assertSame('2026-12', $date->period());
        self::assertTrue(CalendarDate::of('2026-11-30')->isBefore($date));
        self::assertFalse($date->isBefore(CalendarDate::of('2026-12-02')));
        self::assertSame('2028-02-29', CalendarDate::of('2028-02-29')->value);
    }

    #[Test]
    #[TestWith(['2026-02-30'])]
    #[TestWith(['2027-02-29'])]
    #[TestWith(['2026-12-2'])]
    #[TestWith(['02.12.2026'])]
    #[TestWith(['2026-12-02T10:00:00'])]
    #[TestWith([''])]
    public function calendar_date_rejects_invalid_input(string $input): void
    {
        $this->expectException(InvariantViolation::class);

        CalendarDate::of($input);
    }

    #[Test]
    public function document_number_follows_the_monthly_series_format(): void
    {
        self::assertSame('FV/2026/12/000124', DocumentNumber::inSeries(DocumentType::Invoice, CalendarDate::of('2026-12-02'), 124)->value);
        self::assertSame('KOR/2027/01/000001', DocumentNumber::inSeries(DocumentType::Correction, CalendarDate::of('2027-01-31'), 1)->value);

        $this->expectException(InvariantViolation::class);
        DocumentNumber::inSeries(DocumentType::Invoice, CalendarDate::of('2026-12-02'), 0);
    }

    #[Test]
    public function identifiers_are_normalised_uuids(): void
    {
        self::assertSame('0193a0b0-0000-7000-8000-00000000000a', DocumentId::of(' 0193A0B0-0000-7000-8000-00000000000A ')->value);
        self::assertTrue(AccountId::of('0193a0b0-0000-7000-8000-000000000001')->equals(AccountId::of('0193A0B0-0000-7000-8000-000000000001')));
    }

    #[Test]
    #[TestWith(['not-a-uuid'])]
    #[TestWith(['9b2f6a1e-3c4d-4e5f-8a6b-7c8d9e0f1a2b'])] // valid UUID, but version 4
    #[TestWith(['0193a0b0-0000-7000-c000-000000000001'])] // version 7, but wrong variant
    #[TestWith(['0193a0b0000070008000000000000001'])] // no dashes
    public function document_id_must_be_a_uuid_v7(string $input): void
    {
        $this->expectException(InvariantViolation::class);

        DocumentId::of($input);
    }

    #[Test]
    public function account_id_accepts_any_uuid_version(): void
    {
        self::assertSame('9b2f6a1e-3c4d-4e5f-8a6b-7c8d9e0f1a2b', AccountId::of('9b2f6a1e-3c4d-4e5f-8a6b-7c8d9e0f1a2b')->value);
    }

    #[Test]
    public function account_id_rejects_invalid_values(): void
    {
        $this->expectException(InvariantViolation::class);

        AccountId::of('not-a-uuid');
    }
}
