<?php

declare(strict_types=1);

namespace Tests\Unit\Invoicing\Application;

use App\Invoicing\Application\DTOs\DocumentCursor;
use App\Invoicing\Domain\Document\ValueObjects\CalendarDate;
use App\Invoicing\Domain\Document\ValueObjects\DocumentId;
use App\Invoicing\Domain\InvariantViolation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DocumentCursorTest extends TestCase
{
    #[Test]
    public function a_cursor_survives_the_round_trip_through_its_string_form(): void
    {
        $cursor = new DocumentCursor(CalendarDate::of('2026-12-05'), DocumentId::of('0193a0b0-0000-7000-8000-000000000001'));

        $string = $cursor->toString();
        $decoded = DocumentCursor::fromString($string);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $string, 'Safe in a URL without encoding.');
        $this->assertSame('2026-12-05', $decoded->issueDate->value);
        $this->assertTrue($decoded->id->equals($cursor->id));
    }

    #[Test]
    #[TestWith(['not a cursor'])]
    #[TestWith(['MjAyNi0xMi0wNQ'])] // "2026-12-05" without the id
    #[TestWith(['MjAyNi0xMy0wMXwwMTkzYTBiMC0wMDAwLTcwMDAtODAwMC0wMDAwMDAwMDAwMDE'])] // month 13
    public function an_invalid_cursor_is_rejected(string $cursor): void
    {
        $this->expectException(InvariantViolation::class);

        DocumentCursor::fromString($cursor);
    }
}
